"""Optional real-browser HTTP cookie interoperability checks."""
import argparse
import json
import os
from pathlib import Path
import ssl
import subprocess
from tempfile import TemporaryDirectory
from threading import Thread
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlsplit

from playwright.sync_api import sync_playwright


def check(browser_name):
    root = Path(__file__).resolve().parents[2]
    fixtures = json.loads(subprocess.check_output(
        ["php", str(root / "tests/Support/browser-fixtures.php")], text=True
    ))

    class Handler(BaseHTTPRequestHandler):
        def do_GET(self):
            path = urlsplit(self.path).path
            if path == "/read":
                body = json.dumps(self.headers.get_all("Cookie", [])).encode()
            else:
                body = b"{}"
            self.send_response(200)
            self.send_header("Content-Type", "application/json")
            self.send_header("Content-Length", str(len(body)))
            self.send_header("Cache-Control", "no-store")
            for field in fixtures.get(path, []):
                self.send_header("Set-Cookie", field)
            self.end_headers()
            self.wfile.write(body)

        def log_message(self, *_args):
            pass

    with TemporaryDirectory() as directory:
        key = Path(directory) / "key.pem"
        certificate = Path(directory) / "cert.pem"
        subprocess.run(
            ["openssl", "req", "-x509", "-newkey", "rsa:2048", "-nodes",
             "-keyout", str(key), "-out", str(certificate), "-days", "1",
             "-subj", "/CN=localhost", "-addext", "subjectAltName=DNS:localhost,IP:127.0.0.1"],
            check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
        )
        with ThreadingHTTPServer(("127.0.0.1", 0), Handler) as server:
            tls = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
            tls.load_cert_chain(certificate, key)
            server.socket = tls.wrap_socket(server.socket, server_side=True)
            thread = Thread(target=server.serve_forever, daemon=True)
            thread.start()
            base = f"https://127.0.0.1:{server.server_port}"

            try:
                with sync_playwright() as playwright:
                    browser_type = getattr(playwright, browser_name)
                    executable = os.getenv("COOKIE_BROWSER_EXECUTABLE")
                    browser = browser_type.launch(executable_path=executable) if executable else browser_type.launch()
                    try:
                        context = browser.new_context(ignore_https_errors=True)
                        page = context.new_page()
                        page.goto(base + "/issue")
                        cookies = {cookie["name"]: cookie for cookie in context.cookies()}
                        assert set(cookies) == {"__Host-probe", "__Host-secondary"}, cookies
                        probe = cookies["__Host-probe"]
                        assert probe["value"] == "a%2Bb%20%25", probe
                        assert probe["secure"] and probe["httpOnly"] and probe["sameSite"] == "Lax", probe
                        assert probe["path"] == "/" and probe["domain"] == "127.0.0.1", probe
                        assert "__Host-probe" not in page.evaluate("document.cookie")
                        read = page.goto(base + "/read")
                        assert read is not None
                        pairs = "; ".join(read.json()).split("; ")
                        assert "__Host-probe=a%2Bb%20%25" in pairs, pairs
                        assert "__Host-secondary=keep" in pairs, pairs
                        page.goto(base + "/expire")
                        assert {cookie["name"] for cookie in context.cookies()} == {"__Host-secondary"}

                        context.clear_cookies()
                        page.goto(base + "/safe")
                        safe = {cookie["name"]: cookie["value"] for cookie in context.cookies()}
                        assert safe == {"__Host-safe": "a" * (3500 - len("__Host-safe"))}

                        context.clear_cookies()
                        page.goto(base + "/boundary")
                        edge = {cookie["name"]: cookie["value"] for cookie in context.cookies()}
                        if "__Host-edge" in edge:
                            assert edge["__Host-edge"] == "a" * (4096 - len("__Host-edge")), "truncated cookie"
                        # User agents may count attributes differently. A
                        # rejected boundary cookie is an interoperability
                        # observation, not a violation of the producer API.
                        print(f"{browser_name} {browser.version}: secure cookie round trip and expiry passed; "
                              f"3500-byte name/value accepted; 4096-byte name/value "
                              f"{'accepted' if '__Host-edge' in edge else 'rejected'}")
                        context.close()
                    finally:
                        browser.close()
            finally:
                server.shutdown()
                thread.join()


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("browser", choices=("chromium", "firefox", "webkit"))
    check(parser.parse_args().browser)
