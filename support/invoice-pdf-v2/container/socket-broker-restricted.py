#!/usr/bin/python3
"""Private, sequential Unix-socket renderer; synthetic integration candidate."""
import os
import resource
import socket
import signal
import stat
import struct
import subprocess
import tempfile
import time

PATH = "/ipc/render.sock"
RENDER = "/opt/bambodia-invoice-pdf-v2/render.py"
MAX_INPUT = 16384
MAX_OUTPUT = 2097152
PEER_UID = 62000

def exact(conn, length, end):
    result = bytearray()
    while len(result) < length:
        remaining = end - time.monotonic()
        if remaining <= 0:
            raise TimeoutError()
        conn.settimeout(remaining)
        chunk = conn.recv(length - len(result))
        if not chunk:
            raise ValueError("short frame")
        result.extend(chunk)
    return bytes(result)

def child_limits():
    resource.setrlimit(resource.RLIMIT_FSIZE, (MAX_OUTPUT, MAX_OUTPUT))
    resource.setrlimit(resource.RLIMIT_CORE, (0, 0))

def render(data):
    with tempfile.TemporaryFile(dir="/tmp") as f:
        p = subprocess.run(
            ["/usr/bin/python3", "-I", RENDER], input=data,
            stdout=f, stderr=subprocess.DEVNULL, cwd="/tmp",
            env={"PATH":"/usr/bin:/bin","HOME":"/tmp","LANG":"C.UTF-8",
                 "LC_ALL":"C.UTF-8","TZ":"UTC"},
            timeout=13, preexec_fn=child_limits)
        if p.returncode:
            raise ValueError("render rejected")
        f.seek(0)
        pdf = f.read(MAX_OUTPUT + 1)
        if not pdf.startswith(b"%PDF-1.4") or len(pdf) > MAX_OUTPUT:
            raise ValueError("invalid output")
        return pdf

def respond(conn):
    conn.settimeout(2)
    _, uid, _ = struct.unpack("3i", conn.getsockopt(
        socket.SOL_SOCKET, socket.SO_PEERCRED, struct.calcsize("3i")))
    if uid != PEER_UID:
        return
    try:
        end = time.monotonic() + 3
        n, = struct.unpack("!I", exact(conn, 4, end))
        if not 1 <= n <= MAX_INPUT:
            raise ValueError("invalid length")
        data = exact(conn, n, end)
        conn.settimeout(max(0.001, end-time.monotonic()))
        if conn.recv(1):
            raise ValueError("trailing input")
        pdf = render(data)
        conn.settimeout(2)
        conn.sendall(b"\x00" + struct.pack("!I", len(pdf)) + pdf)
    except (OSError, ValueError, subprocess.SubprocessError):
        try:
            conn.settimeout(1)
            conn.sendall(b"\x01\x00\x00\x00\x00")
        except OSError:
            pass

def main():
    # PID 1 must explicitly handle SIGTERM for an orderly container stop.
    def stop(_signum, _frame):
        raise SystemExit(0)
    signal.signal(signal.SIGTERM, stop)
    os.umask(0o117)
    if os.path.lexists(PATH):
        raise RuntimeError("socket path already exists")
    with socket.socket(socket.AF_UNIX, socket.SOCK_STREAM) as server:
        server.bind(PATH)
        os.chmod(PATH, 0o660)
        if stat.S_IMODE(os.stat(PATH).st_mode) != 0o660:
            raise RuntimeError("socket mode")
        server.listen(4)
        while True:
            conn, _ = server.accept()
            with conn:
                try:
                    respond(conn)
                except OSError:
                    pass

if __name__ == "__main__":
    main()
