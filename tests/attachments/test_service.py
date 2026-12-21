#!/usr/bin/env python3
"""Exercise the attachment service with real uploads and disposable metadata."""
import hashlib
import base64
import json
import os
from pathlib import Path
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
import urllib.error
import urllib.request


def main():
    with tempfile.TemporaryDirectory() as temporary:
        root = Path(temporary)
        storage = root / 'storage'
        storage.mkdir()
        with socket.socket() as sock:
            sock.bind(('127.0.0.1', 0))
            port = sock.getsockname()[1]
        environment = dict(os.environ, ATTACHMENT_TEST_ROOT=str(storage),
                           ATTACHMENT_TEST_DB=str(root / 'metadata.sqlite'))
        router = Path(__file__).with_name('router.php').resolve()
        with (root / 'server.log').open('w') as log:
            server = subprocess.Popen(['php', '-d', 'upload_max_filesize=24M', '-d', 'post_max_size=32M',
                                       '-d', 'max_file_uploads=25', '-S', f'127.0.0.1:{port}', str(router)],
                                      env=environment, stdout=log, stderr=log)
            try:
                def request(query='', files=None, permission=2, description=''):
                    headers = {'Test-Permission': str(permission)}
                    body = None
                    if files is not None:
                        boundary = 'attachment-test-boundary'
                        pieces = [f'--{boundary}\r\nContent-Disposition: form-data; name="description"\r\n\r\n{description}\r\n'.encode()]
                        for name, content in files:
                            pieces += [f'--{boundary}\r\nContent-Disposition: form-data; name="files[]"; filename="{name}"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode(), content, b'\r\n']
                        pieces += [f'--{boundary}--\r\n'.encode()]
                        body = b''.join(pieces)
                        headers['Content-Type'] = f'multipart/form-data; boundary={boundary}'
                    req = urllib.request.Request(f'http://127.0.0.1:{port}/?{query}', data=body, headers=headers)
                    try:
                        with urllib.request.urlopen(req) as response:
                            return response.status, json.load(response)
                    except urllib.error.HTTPError as error:
                        return error.code, json.load(error)

                for _ in range(100):
                    try:
                        assert request()[0] == 200
                        break
                    except (OSError, AssertionError):
                        if server.poll() is not None:
                            raise RuntimeError((root / 'server.log').read_text())
                        time.sleep(0.05)
                else:
                    raise RuntimeError('Test server did not start')

                pdf = b'%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n'
                status, files = request('action=upload', [('diagram.pdf', pdf)], description='Rack diagram')
                assert status == 200 and len(files) == 1, files
                attachment_id = files[0]['id']
                assert request(f'action=download&id={attachment_id}', permission=1)[1]['sha256'] == hashlib.sha256(pdf).hexdigest()
                download_headers = request(f'action=headers&id={attachment_id}', permission=1)[1]
                assert 'Content-Type: application/octet-stream' in download_headers
                assert any(h.startswith('Content-Disposition: attachment;') for h in download_headers)
                inline_headers = request(f'action=headers&id={attachment_id}&open=1', permission=1)[1]
                assert 'Content-Type: application/pdf' in inline_headers
                assert any(h.startswith('Content-Disposition: inline;') for h in inline_headers)
                assert 'X-Content-Type-Options: nosniff' in inline_headers
                assert 'Cross-Origin-Opener-Policy: same-origin' in inline_headers
                assert request(f'action=headers&id={attachment_id}&open=1', permission=0)[0] == 400
                assert request(permission=0)[0] == 400
                assert request(f'action=download&id={attachment_id}', permission=0)[0] == 400
                assert request('action=upload', [('no.pdf', pdf)], permission=1)[0] == 400
                assert request(f'action=delete&id={attachment_id}', permission=1)[0] == 400
                assert request('action=upload&type=invalid', [('no.pdf', pdf)])[0] == 400
                assert request('action=upload&object_id=999', [('no.pdf', pdf)])[0] == 400
                assert request('action=upload', [('fake.pdf', b'<?php echo 1;')])[0] == 400
                assert request('action=upload', [('empty.pdf', b'')])[0] == 400
                assert request('action=upload', [('too-big.pdf', pdf + b' ' * (20 * 1024 * 1024))])[0] == 400
                assert request('action=upload', [(f'{i}.pdf', pdf) for i in range(21)])[0] == 400
                assert request('action=upload', [('no.pdf', pdf)], description='x' * 2001)[0] == 400
                assert request('action=upload', [('ok.pdf', pdf), ('fail.pdf', pdf)])[0] == 400
                assert len(request()[1]) == 1
                assert len(list(storage.rglob('*.pdf'))) == 1

                # Rack and location IDs do not share metadata or storage folders.
                status, rack_files = request('action=upload&type=rack', [('rack.pdf', pdf)])
                assert status == 200 and len(rack_files) == 1
                assert len(request()[1]) == 1
                assert request('object_id=999')[0] == 400

                # A database filename must never allow traversal or symlink access.
                db = sqlite3.connect(root / 'metadata.sqlite')
                original_name = files[0]['stored_filename']
                db.execute('UPDATE objectAttachments SET stored_filename = ? WHERE id = ?', ('../../outside.pdf', attachment_id))
                db.commit()
                assert request(f'action=download&id={attachment_id}')[0] == 400
                db.execute('UPDATE objectAttachments SET stored_filename = ? WHERE id = ?', (original_name, attachment_id))
                db.commit()
                path = storage / 'location' / '1' / original_name
                # Inline serving must inspect the current bytes, not trust metadata.
                path.write_bytes(b'<html><script>alert(1)</script></html>')
                assert request(f'action=headers&id={attachment_id}&open=1')[0] == 400
                assert request(f'action=headers&id={attachment_id}')[0] == 200
                path.write_bytes(pdf)
                path.unlink()
                outside = root / 'outside.pdf'
                outside.write_bytes(pdf)
                path.symlink_to(outside)
                assert request(f'action=download&id={attachment_id}')[0] == 400

                path.unlink()
                path.write_bytes(pdf)
                assert request(f'action=delete&id={attachment_id}')[0] == 200
                assert not path.exists()
                assert request(f'action=download&id={attachment_id}')[0] == 400

                png = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0AAAAABJRU5ErkJggg==')
                status, image_files = request('action=upload', [('photo.png', png)])
                assert status == 200, image_files
                image_id = image_files[0]['id']
                image_status, image_headers = request(f'action=headers&id={image_id}&open=1')
                assert 'Content-Type: image/png' in image_headers, (image_files, image_status, image_headers)
                image_path = storage / 'location' / '1' / image_files[0]['stored_filename']
                image_path.write_bytes(pdf)
                assert request(f'action=headers&id={image_id}&open=1')[0] == 400

                # Existing symlinked directories must not be followed on upload.
                shutil.rmtree(storage / 'location')
                (storage / 'location').symlink_to(root, target_is_directory=True)
                assert request('action=upload', [('no.pdf', pdf)])[0] == 400
                storage.rename(root / 'storage-away')
                assert request()[0] == 400
                db.close()
                print('PASS: multipart upload/download/delete, permissions, object isolation, MIME/size/count validation, batch rollback, traversal/symlink rejection, inline PDF/PNG headers and MIME revalidation')
            finally:
                server.terminate()
                server.wait(timeout=10)


if __name__ == '__main__':
    main()
