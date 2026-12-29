#!/usr/bin/env python3
"""WebP and GIF sharing previews and non-blocking page saves in a disposable installation."""
import json
import os
import subprocess
import tempfile
from pathlib import Path
from urllib.parse import urlsplit, unquote
from support import Client, Site, write_json

with tempfile.TemporaryDirectory(prefix='nibbly-og-') as tmp:
    site = Site(tmp)
    base = site.root
    media = base / 'assets/images'
    cache = base / 'assets/images-sizes'
    src = media / 'social/A B.webp'
    src.parent.mkdir(exist_ok=True)
    path = '/assets/images/social/A%20B.webp'
    page = base / 'content/pages/en_home.json'

    def php(code, *args, options=()):
        code = """require 'includes/seo-helper.php'; require_once 'includes/media-sizes.php';
            define('NIBBLY_SITE_URL','https://example.test'); """ + code
        return subprocess.check_output(['php', *options, '-r', code, *map(str, args)], cwd=base, text=True).strip()

    def context(data, health=False, options=()):
        content = json.dumps({'data': data, 'healthOnly': health})
        return json.loads(php('echo json_encode(nibblySeoContext(json_decode($argv[1],true)));', content, options=options))

    def make_source(width, height):
        php("""$im=imagecreatetruecolor((int)$argv[2],(int)$argv[3]);
            imagealphablending($im, false); imagesavealpha($im,true);
            imagefill($im,0,0,imagecolorallocatealpha($im,0,0,0,127));
            imagewebp($im,$argv[1]);""", src, width, height)

    make_source(1600, 800)
    php("""$im=imagecreatetruecolor(5,3);
        imagepng($im,'assets/images/default.png'); imagejpeg($im,'assets/images/plain.jpg');""")
    original = src.read_bytes()
    record = {'title':'Page', 'image':path}
    jpeg = cache / 'social/A B.webp.og.jpg'
    assert context(record, True)['ogImage'] and not jpeg.exists()
    assert not context(record, options=['-d','disable_functions=imagejpeg'])['ogImage']
    first = context(record)
    assert unquote(urlsplit(first['ogImage']).path) == '/' + jpeg.relative_to(base).as_posix()
    assert (first['ogImageWidth'], first['ogImageHeight']) == (1200, 600)
    assert jpeg.read_bytes().startswith(b'\xff\xd8')
    assert int(php('echo imagecolorat(imagecreatefromjpeg($argv[1]),0,0);', jpeg)) == 0xffffff
    stat = jpeg.stat()
    assert context({'seo':{'ogImage':path+'?rev=1'}})['ogImage'] == first['ogImage']
    assert jpeg.stat().st_ino == stat.st_ino and src.read_bytes() == original
    make_source(300, 450)
    stamp = int(stat.st_mtime) + 10
    os.utime(src,(stamp,stamp))
    changed = context(record)
    assert changed['ogImage'] != first['ogImage']
    assert (changed['ogImageWidth'],changed['ogImageHeight']) == (300,450)
    for img in ['plain.jpg','default.png']:
        url='/assets/images/'+img
        assert context({'seo':{'ogImage':url}})['ogImage']=='https://example.test'+url
    assert php('echo json_encode(nibblyMediaSizesOrphans());') == '[]'
    # Two frames (red, blue). Only the first frame should appear in the JPEG.
    gif = media / 'social/A B.GIF'
    gif_url = '/assets/images/social/A%20B.GIF'
    animation = bytes.fromhex('47494638396101000100800000ff00000000ff'
                              '21f904000a0000002c0000000001000100000202440100'
                              '21f904000a0000002c00000000010001000002024c01003b')
    gif.write_bytes(animation)
    gif_jpeg = cache / 'social/A B.GIF.og.jpg'
    gif_record = {'image': gif_url}
    assert not context(gif_record, options=['-d', 'disable_functions=imagecreatefromgif'])['ogImage']
    assert context(gif_record, True)['ogImage'] and not gif_jpeg.exists()
    meta = context(gif_record)
    assert unquote(urlsplit(meta['ogImage']).path) == '/' + gif_jpeg.relative_to(base).as_posix()
    red = int(php('echo imagecolorat(imagecreatefromjpeg($argv[1]),0,0);', gif_jpeg))
    assert red >> 16 > 240 and (red & 0xffff) < 0x1010
    assert gif.read_bytes() == animation
    assert php('echo json_encode(nibblyMediaSizesOrphans());') == '[]'
    sibling = cache / 'social/A B-640.webp'
    sibling.write_bytes(original)
    php("nibblyMediaSizesRelocate('social/A B.GIF',false,'b.gif',true);")
    assert not gif_jpeg.exists() and (base/'assets/images-sizes-trash/b.gif.og.jpg').exists()
    assert sibling.exists() and jpeg.exists()
    php("nibblyMediaSizesRelocate('b.gif',true,'social/A B.GIF',false);")
    assert gif_jpeg.exists()
    php("nibblyMediaSizesForget('social/A B.GIF',false);")
    assert not gif_jpeg.exists() and sibling.exists() and jpeg.exists()
    (media/'invalid.gif').write_bytes(original)
    assert not context({'image':'/assets/images/invalid.gif'})['ogImage']
    assert not context({'image':'https://external.example/a.gif'})['ogImage']
    print('PASS animated GIF first frame, source preservation, path, codec, and independent JPEG lifecycle')

    php("nibblyMediaSizesRelocate('social/A B.webp',false,'b.webp',true);")
    assert not jpeg.exists() and (base/'assets/images-sizes-trash/b.webp.og.jpg').exists()
    php("nibblyMediaSizesRelocate('b.webp',true,'social/A B.webp',false);")
    assert jpeg.exists()
    php("nibblyMediaSizesForget('social/A B.webp',false);")
    assert not jpeg.exists()
    (media/'bad.webp').write_text('invalid image')
    (media/'link.webp').symlink_to(src)
    (media/'dir').symlink_to(media/'social')
    for bad in ['https://outside.example/image.webp','/assets/images/dir/A%20B.webp',
                '/assets/images/link.webp','/assets/images/%2e%2e/example.webp','/assets/images/bad.webp']:
        assert not context({'image':bad})['ogImage'],bad
    jpeg.mkdir()
    assert context({'image':path,'sections':[{'src':'/assets/images/plain.jpg'}]})['ogImage'].endswith('/plain.jpg')
    jpeg.rmdir()
    write_json(base/'content/settings.json',{'seo':{'defaultOgImage':'/assets/images/default.png'}})
    assert context({'seo':{'ogImage':'/assets/images/bad.webp'}})['ogImage'].endswith('/default.png')
    assert context({'seo':{'ogImage':path}})['ogImage'].split('?')[0].endswith('.jpg')
    print('PASS JPEG dimensions, white background, reuse, refresh, original, lifecycle, path safety and fallbacks')

    site.start()
    try:
        admin = Client(site).login()
        for value, expected in [(path,path), (gif_url,gif_url), ('../assets/images/social/A%20B.webp',path),
                                ('/assets/images/other.svg',''), ('/assets/images/%2e%2e/file.webp',''),
                                ('https://example.test/a.webp',''), ('/assets/images/bad.webp','/assets/images/bad.webp')]:
            revision = admin.api('load',page='en_home')[1]['revision']
            doc = json.loads(page.read_text())
            doc.update(title='Edited '+value, image=path, seo={'ogImage':value})
            status, response = admin.api('save',page='en_home',content=json.dumps(doc),revision=revision)
            assert status==200 and response['success'],response
            stored=json.loads(page.read_text())
            assert stored['title']==doc['title'] and stored['image']==path and stored['seo']['ogImage']==expected
        revision=admin.api('load-page-tools', contentPage='en_home')[1]['data']['revision']
        patch={'metadata':{'seo':{'ogImage':path}}}
        status,response=admin.api('page-tools-save',contentPage='en_home',revision=revision,patch=json.dumps(patch))
        assert status==200 and json.loads(page.read_text())['seo']['ogImage']==path,response
        settings=admin.api('load-settings')[1]
        status,response=admin.api('save-settings',revision=settings['revision'],settings=json.dumps({'seo':{'defaultOgImage':path}}))
        assert status==200 and response['success'],response
        assert json.loads((base/'content/settings.json').read_text())['seo']['defaultOgImage']==path
        settings=admin.api('load-settings')[1]
        status,response=admin.api('save-settings',revision=settings['revision'],settings=json.dumps({'seo':{'defaultOgImage':gif_url}}))
        assert status==200 and response['success'],response
        assert context({})['ogImage'].split('?')[0].endswith('.GIF.og.jpg')
        print('PASS page save, page tools and site-wide WebP and GIF selection')
    finally:
        site.close()
