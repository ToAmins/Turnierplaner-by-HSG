"""Render a local HTML file to PDF via the installed Chrome (DevTools Protocol).

Usage: python html2pdf.py <input.html> <output.pdf>
"""
import base64
import json
import os
import pathlib
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import urllib.request

import websocket

CHROME = os.environ.get("CHROME", r"C:\Program Files\Google\Chrome\Application\chrome.exe")

FOOTER = (
    '<div style="width:100%;font-family:Arial,sans-serif;font-size:7.5pt;'
    'color:#6B7789;padding:0 17mm;display:flex;justify-content:space-between;">'
    '<span>Handball Turnierplaner &middot; Benutzerhandbuch 1.15.1</span>'
    '<span>Seite <span class="pageNumber"></span> von <span class="totalPages"></span></span>'
    '</div>'
)


def free_port():
    with socket.socket() as s:
        s.bind(("127.0.0.1", 0))
        return s.getsockname()[1]


class CDP:
    def __init__(self, url):
        # Chrome rejects WebSocket handshakes that carry an Origin header.
        self.ws = websocket.create_connection(url, timeout=90, suppress_origin=True)
        self.n = 0

    def send(self, method, **params):
        self.n += 1
        self.ws.send(json.dumps({"id": self.n, "method": method, "params": params}))
        while True:
            msg = json.loads(self.ws.recv())
            if msg.get("id") == self.n:
                if "error" in msg:
                    raise RuntimeError(f"{method}: {msg['error']}")
                return msg.get("result", {})

    def close(self):
        try:
            self.ws.close()
        except Exception:
            pass


def main():
    src = pathlib.Path(sys.argv[1]).resolve()
    out = pathlib.Path(sys.argv[2]).resolve()
    file_url = src.as_uri()

    port = free_port()
    profile = tempfile.mkdtemp(prefix="chrome-pdf-")

    proc = subprocess.Popen(
        [
            CHROME,
            "--headless=new",
            "--disable-gpu",
            "--no-first-run",
            "--no-default-browser-check",
            "--disable-extensions",
            "--hide-scrollbars",
            f"--remote-debugging-port={port}",
            f"--user-data-dir={profile}",
            "about:blank",
        ],
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
    )

    try:
        # Wait for the debugging endpoint.
        browser_ws = None
        for _ in range(120):
            try:
                with urllib.request.urlopen(
                    f"http://127.0.0.1:{port}/json/version", timeout=1
                ) as r:
                    browser_ws = json.load(r)["webSocketDebuggerUrl"]
                break
            except Exception:
                time.sleep(0.25)
        if not browser_ws:
            raise RuntimeError("Chrome DevTools endpoint did not come up")

        browser = CDP(browser_ws)
        target = browser.send("Target.createTarget", url="about:blank")["targetId"]
        browser.close()

        page = CDP(f"ws://127.0.0.1:{port}/devtools/page/{target}")
        page.send("Page.enable")

        page.send("Page.navigate", url=file_url)

        # Wait for the load event, then for webfonts to settle.
        deadline = time.time() + 60
        while time.time() < deadline:
            msg = json.loads(page.ws.recv())
            if msg.get("method") == "Page.loadEventFired":
                break

        # `document.fonts.ready` alone can resolve before every face has
        # arrived, which silently drops the page back to system fonts.
        # Request each face explicitly, then report what actually resolved.
        font_check = """
        (async () => {
          const specs = [
            "500 16px Archivo", "600 16px Archivo", "700 16px Archivo",
            "400 16px 'IBM Plex Sans'", "500 16px 'IBM Plex Sans'",
            "600 16px 'IBM Plex Sans'", "italic 400 16px 'IBM Plex Sans'",
            "400 16px 'IBM Plex Mono'", "500 16px 'IBM Plex Mono'"
          ];
          await Promise.all(specs.map(s => document.fonts.load(s).catch(() => null)));
          await document.fonts.ready;
          return specs.map(s => (document.fonts.check(s) ? "  ok   " : "  MISS ") + s).join("\\n");
        })()
        """
        res = page.send(
            "Runtime.evaluate",
            expression=font_check,
            awaitPromise=True,
            returnByValue=True,
        )
        print("Schriften:")
        print(res["result"]["value"])

        time.sleep(2.0)  # let late layout settle

        result = page.send(
            "Page.printToPDF",
            printBackground=True,
            preferCSSPageSize=False,
            paperWidth=8.27,      # A4
            paperHeight=11.69,
            marginTop=0.787,      # 20 mm
            marginBottom=0.709,   # 18 mm
            marginLeft=0.669,     # 17 mm
            marginRight=0.669,
            displayHeaderFooter=True,
            headerTemplate="<div></div>",
            footerTemplate=FOOTER,
        )
        page.close()

        out.parent.mkdir(parents=True, exist_ok=True)
        out.write_bytes(base64.b64decode(result["data"]))
        print(f"OK {out}  ({out.stat().st_size / 1024:.0f} KB)")

    finally:
        proc.terminate()
        try:
            proc.wait(timeout=10)
        except Exception:
            proc.kill()
        shutil.rmtree(profile, ignore_errors=True)


if __name__ == "__main__":
    main()
