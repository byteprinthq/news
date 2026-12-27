"""Other sides for tests/watch.php: websites and game ports that are right, wrong, slow or silent. Give it the names it should have in the network of the test panel:
docker run -d --rm --network <network of the panel> --network-alias side -v <tests>:/t:ro python:3-alpine python /t/side.py"""
import http.server, json, socket, socketserver, struct, threading, time

MAGIC = bytes.fromhex("00ffff00fefefefefdfdfdfd12345678")
hits = []


class Site(http.server.BaseHTTPRequestHandler):
    def log_message(self, *_): pass

    def do_GET(self):
        path, _, query = self.path.partition("?")
        if path != "/hits": hits.append([self.headers.get("Host"), self.path])
        if path == "/hits":
            body = json.dumps(hits).encode(); hits.clear()
        elif path.startswith("/code/"):
            return self.say(int(path[6:]), b"x")
        elif path == "/to":
            self.send_response(302); self.send_header("Location", query); self.send_header("Content-Length", "0"); return self.end_headers()
        elif path.startswith("/hop/"):
            n = int(path[5:])
            if n: self.send_response(302); self.send_header("Location", f"/hop/{n - 1}"); self.send_header("Content-Length", "0"); return self.end_headers()
            body = b"there"
        elif path == "/slow":
            time.sleep(20); body = b"late"
        elif path == "/drip":
            self.send_response(200); self.end_headers()
            try:
                for _ in range(200): self.wfile.write(b"."); self.wfile.flush(); time.sleep(.2)
            except OSError: pass
            return
        elif path == "/huge":
            self.send_response(200); self.end_headers()
            try:
                for _ in range(400): self.wfile.write(b"x" * 65536)
                self.wfile.write(b"needle")
            except OSError: pass
            return
        elif path == "/orders": return self.say(503, b"")
        elif path == "/empty": body = b""
        else: body = "Welcome to the shop. Größe 42, أهلا".encode()
        self.say(200, body)

    def say(self, code, body):
        self.send_response(code); self.send_header("Content-Length", str(len(body))); self.end_headers(); self.wfile.write(body)


def tcp(port, talk):
    class Line(socketserver.BaseRequestHandler):
        def handle(self):
            try: talk(self.request)
            except OSError: pass
    class Many(socketserver.ThreadingTCPServer): allow_reuse_address = True; daemon_threads = True; request_queue_size = 200
    threading.Thread(target=Many(("0.0.0.0", port), Line).serve_forever, daemon=True).start()


def number(value):
    out = b""
    while True:
        low, value = value & 127, value >> 7
        out += bytes([low | (128 if value else 0)])
        if not value: return out


def java(line, slices=1):
    line.recv(512)
    said = json.dumps({"version": {"name": "1.21", "protocol": 767}, "players": {"max": 20, "online": 3}, "description": "Hi " * 200}).encode()
    body = b"\0" + number(len(said)) + said; body = number(len(body)) + body
    step = max(1, len(body) // slices)
    for n in range(0, len(body), step): line.sendall(body[n:n + step]); slices > 1 and time.sleep(.05)
    time.sleep(1)


def udp(port, answer):
    door = socket.socket(socket.AF_INET, socket.SOCK_DGRAM); door.bind(("0.0.0.0", port)); seen = {}
    def run():
        while True:
            said, who = door.recvfrom(2048); seen[who] = seen.get(who, 0) + 1
            back = answer(said, seen[who])
            if back: door.sendto(back, who)
    threading.Thread(target=run, daemon=True).start()


pong = lambda said, _: b"\x1c" + said[1:9] + b"\0" * 8 + MAGIC + struct.pack(">H", 4) + b"MCPE"
tcp(25565, java)
tcp(25566, lambda line: java(line, 20))
tcp(25567, lambda line: (line.recv(512), line.sendall(b"HTTP/1.1 400 Bad Request\r\n\r\n")))
tcp(25568, lambda line: time.sleep(30))
tcp(25569, lambda line: line.close())
udp(19132, pong)
udp(19133, lambda said, n: pong(said, n) if n > 1 else None)  # the first packet gets lost
udp(19134, lambda said, _: b"\x1cnonsense")
class Web(http.server.ThreadingHTTPServer): request_queue_size = 200
Web(("0.0.0.0", 8080), Site).serve_forever()
