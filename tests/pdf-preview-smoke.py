"""First-page WebP, manual refresh and lifecycle through the authenticated media API."""
import io
import json
import shutil
import subprocess
import tempfile
import uuid
import zipfile
from urllib.parse import urlsplit

from support import Client, Site


def two_page_pdf():
    objects = [b"<< /Type /Catalog /Pages 2 0 R >>", b"<< /Type /Pages /Count 2 /Kids [3 0 R 5 0 R] >>"]
    for size, color in [(b"300 150", b"1 0 0"), (b"150 300", b"0 0 1")]:
        drawing = color + b" rg 0 0 " + size + b" re f"
        objects += [
            b"<< /Type /Page /Parent 2 0 R /Resources << >> /MediaBox [0 0 " + size +
            b"] /Contents %d 0 R >>" % (len(objects) + 2),
            b"<< /Length %d >>\nstream\n" % len(drawing) + drawing + b"\nendstream",
        ]
    pdf = b"%PDF-1.4\n"
    offsets = []
    for index, obj in enumerate(objects, 1):
        offsets.append(len(pdf))
        pdf += b"%d 0 obj\n" % index + obj + b"\nendobj\n"
    start = len(pdf)
    return (pdf + b"xref\n0 7\n0000000000 65535 f \n" +
            b"".join(b"%010d 00000 n \n" % offset for offset in offsets) +
            b"trailer\n<< /Size 7 /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n" % start)


def upload(client, action, name, data, mime):
    boundary = uuid.uuid4().hex.encode()
    parts = [b'Content-Disposition: form-data; name="' + key.encode() + b'"\r\n\r\n' + value.encode()
             for key, value in {"csrf_token": client.csrf, "action": action, "type": "document"}.items()]
    parts.append(b'Content-Disposition: form-data; name="file"; filename="' + name.encode() +
                 b'"\r\nContent-Type: ' + mime.encode() + b'\r\n\r\n' + data)
    body = b''.join(b'--' + boundary + b'\r\n' + part + b'\r\n' for part in parts) + b'--' + boundary + b'--\r\n'
    _, _, raw = client.request('/admin/api.php', body, 'POST', {'Content-Type': 'multipart/form-data; boundary=' + boundary.decode()})
    result = json.loads(raw)
    assert result['success'], result
    return result['data']


with tempfile.TemporaryDirectory(prefix='nibbly-pdf-cover-') as folder:
    site = Site(folder).start()
    try:
        admin = Client(site).login()
        pdf = two_page_pdf()
        uploaded = upload(admin, 'upload-media', 'issue.pdf', pdf, 'application/pdf')
        assert (site.root / 'assets/documents/issue.pdf').read_bytes() == pdf
        if not uploaded['pdfPreviewCreated']:
            # Hosts without a renderer must still accept PDFs. On CI with Poppler we expect rendering.
            assert not shutil.which('pdftoppm'), uploaded
            assert not admin.api('generate-pdf-preview', filename='issue.pdf')[1]['success']
            print('PASS PDF upload and recoverable error without a PDF renderer')
        else:
            def cover(name):
                items = json.loads(admin.request('/admin/api.php?action=list-media&type=document')[2])['data']['items']
                item = next(i for i in items if i['name'] == name)
                return site.root / urlsplit(item['thumb']).path.removeprefix('../')

            first = cover('issue.pdf')
            dimensions = subprocess.check_output(['php', '-r',
                '$s=getimagesize($argv[1]);echo json_encode([$s[0],$s[1],$s["mime"]]);', str(first)])
            width, height, mime = json.loads(dimensions)
            assert width == height * 2 and max(width, height) <= 800 and mime == 'image/webp'
            first.unlink()  # simulate a PDF from before the feature
            assert admin.api('generate-pdf-preview', filename='issue.pdf')[1]['success']
            previous = first.read_bytes()
            assert admin.api('generate-pdf-preview', filename='issue.pdf', csrf_token='invalid')[0] == 403
            assert admin.api('generate-pdf-preview', filename='../issue.pdf')[0] == 400
            source = site.root / 'assets/documents/issue.pdf'
            source.write_bytes(b'%PDF-broken')
            assert not admin.api('generate-pdf-preview', filename='issue.pdf')[1]['success']
            assert first.read_bytes() == previous
            source.write_bytes(pdf)
            assert admin.api('rename-media', type='document', filename='issue.pdf', newName='cover.pdf')[1]['success']
            assert not first.exists() and cover('cover.pdf').read_bytes() == previous
            assert admin.api('move-media', type='document', filename='cover.pdf', folder='books')[1]['success']
            moved = cover('books/cover.pdf')
            assert moved.read_bytes() == previous
            assert admin.api('delete-media', type='document', filename='books/cover.pdf')[1]['success']
            assert not moved.exists()
            assert admin.api('restore-media', type='document', filename='books/cover.pdf')[1]['success']
            assert cover('books/cover.pdf').is_file()
            archive = io.BytesIO()
            with zipfile.ZipFile(archive, 'w') as bundle:
                bundle.writestr('batch.pdf', pdf)
            imported = upload(admin, 'unzip-media', 'docs.zip', archive.getvalue(), 'application/zip')
            assert cover(imported['imported'][0]['name']).is_file()
            print('PASS PDF upload, first page, WebP, regeneration, failure recovery, move, rename, trash, restore and ZIP')
    finally:
        site.close()
