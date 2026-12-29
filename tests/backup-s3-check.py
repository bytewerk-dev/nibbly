"""Offline S3 request comparison with the AWS SDK. Requires botocore, no AWS account."""
from datetime import datetime
import hashlib
import json
from pathlib import Path
import subprocess
import tempfile
from unittest.mock import patch
from urllib.parse import quote

from botocore.auth import S3SigV4Auth
from botocore.awsrequest import AWSRequest
from botocore.credentials import Credentials
from support import copy_core


def exercise(root):
    path = root / 'includes/backup-helper.php'
    source = path.read_text()
    marker = 'function backupRemoteSendFile(string $filePath, string $url, array $options): void {'
    assert source.count(marker) == 1
    # Intercept the request before transport in the disposable site only.
    path.write_text(source.replace(marker, marker + """
        echo json_encode([$url, $options]);
        return;
    """))
    payload = b'Nibbly synthetic S3 payload\x00\xff'
    name = 'test-backup-2026-01-01_030000-manual.zip'
    (root/name).write_bytes(payload)
    php = """
        require 'includes/backup-helper.php';
        backupRemoteUploadS3($argv[1], ['settings'=>json_decode($argv[2],true)], $argv[3]);
    """
    for region, endpoint, expected_host in [
        ('eu-central-1', '', 's3.eu-central-1.amazonaws.com'),
        ('', '', 's3.us-east-1.amazonaws.com'),
        ('us-east-1', 'https://store.invalid:9443/storage', 'store.invalid:9443'),
    ]:
        for path_style in (True, False):
            for folder in ('test-site', 'editorial/test-site'):
                settings = dict(region=region, endpoint=endpoint, bucket='fixture', path_style=path_style,
                                prefix='A B/ö+%', access_key='TEST', secret_key='test-only')
                url, options = json.loads(subprocess.check_output(
                    ['php', '-r', php, name, json.dumps(settings), folder], cwd=root))
                host = ('' if path_style else 'fixture.') + expected_host
                base = '/storage' if endpoint else ''
                bucket = '/fixture' if path_style else ''
                key = quote(settings['prefix'] + '/' + folder + '/' + name)
                assert url == 'https://' + host + base + bucket + '/' + key, url
                headers = dict(h.split(': ', 1) for h in options['headers'])
                assert options['method'] == 'PUT' and headers['Host'] == host
                assert headers['x-amz-content-sha256'] == hashlib.sha256(payload).hexdigest()
                now = datetime.strptime(headers['x-amz-date'], '%Y%m%dT%H%M%SZ')
                request = AWSRequest(method='PUT', url=url, data=payload, headers={'Host':host})
                signer = S3SigV4Auth(Credentials('TEST', 'test-only'), 's3', region or 'us-east-1')
                with patch('botocore.auth.get_current_datetime', return_value=now):
                    signer.add_auth(request)
                assert headers['Authorization'] == request.headers['Authorization'], url
                for obj,cursor in [(name,''), ('',''), ('','A+B/=')]:
                    get = """require 'includes/backup-helper.php';
                        echo json_encode(backupS3Request(['settings'=>json_decode($argv[1],true)],$argv[2],$argv[3],null,$argv[4]));"""
                    url,options,prefix = json.loads(subprocess.check_output(
                        ['php','-r',get,json.dumps(settings),folder,obj,cursor],cwd=root))
                    assert prefix == settings['prefix']+'/'+folder+'/'
                    assert options['method']=='GET'
                    if obj: assert url.endswith('/'+key)
                    else:
                        assert 'list-type=2&prefix='+quote(prefix,safe='') in url
                        if cursor: assert 'continuation-token=A%2BB%2F%3D' in url
                    headers = dict(h.split(': ',1) for h in options['headers'])
                    now = datetime.strptime(headers['x-amz-date'], '%Y%m%dT%H%M%SZ')
                    request = AWSRequest(method='GET',url=url,headers={'Host':host})
                    with patch('botocore.auth.get_current_datetime', return_value=now):
                        signer.add_auth(request)
                    assert headers['Authorization']==request.headers['Authorization'],url
    print('PASS 48 offline S3 requests against botocore, PUT, GET and paginated lists, path/host, both scopes, UTF-8')


with tempfile.TemporaryDirectory(prefix='nb-s3-') as tmp:
    exercise(copy_core(Path(tmp)))
