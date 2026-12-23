"""A registry for the tests, and a mail server that keeps what it gets.

The days left of a domain come from DAYS, or from a file days-<domain>. Every question is a line in asked.txt, every
email ends with ===== in mails.txt.
"""
import http.server
import json
import socketserver
import threading
import time

DAYS = {'github.com': 5, 'python.org': 200, 'bbc.co.uk': 90}


class Registry(http.server.BaseHTTPRequestHandler):
    def do_GET(self):
        name = self.path.rsplit('/', 1)[-1]
        with open('asked.txt', 'a') as asked:
            asked.write(name + '\n')
        if self.path == '/dns.json':
            code, body = 200, {'services': [[['com', 'org', 'uk'], ['http://127.0.0.1:8099/']]]}
        elif name in DAYS:
            try:
                left = int(open('days-' + name).read())
            except OSError:
                left = DAYS[name]
            # The last second of a day, so that the same day always gives the same answer, as a real registry does.
            when = time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime((time.time() // 86400 + left + 1) * 86400 - 1))
            code, body = 200, {'objectClassName': 'domain', 'events': [
                {'eventAction': 'registration', 'eventDate': '2007-10-09T18:20:50Z'},
                {'eventAction': 'expiration', 'eventDate': when}]}
        elif name in ('nodate.com', 'co.uk'):
            code, body = 200, {'objectClassName': 'domain', 'events': []}
        else:
            code, body = 404, {'errorCode': 404}
        data = json.dumps(body).encode()
        self.send_response(code)
        self.send_header('Content-Type', 'application/rdap+json')
        self.send_header('Content-Length', str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def log_message(self, *a):
        pass


class Mail(socketserver.StreamRequestHandler):
    def handle(self):
        self.wfile.write(b'220 test\r\n')
        while line := self.rfile.readline():
            word = line[:4].upper()
            if word == b'DATA':
                self.wfile.write(b'354 go on\r\n')
                text = b''
                while (line := self.rfile.readline()) != b'.\r\n':
                    text += line
                with open('mails.txt', 'ab') as mails:
                    mails.write(text.replace(b'\r\n', b'\n') + b'\n=====\n')
            self.wfile.write(b'221 bye\r\n' if word == b'QUIT' else b'250 ok\r\n')
            if word == b'QUIT':
                break


threading.Thread(target=http.server.ThreadingHTTPServer(('127.0.0.1', 8099), Registry).serve_forever).start()
socketserver.ThreadingTCPServer.allow_reuse_address = True
socketserver.ThreadingTCPServer(('127.0.0.1', 1025), Mail).serve_forever()
