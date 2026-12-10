#!/usr/bin/env python3
"""Read a Server-Sent Events stream and print when each `data:` line arrived (seconds from the start).

    scripts/stream-timing.py <url>     # one line per chunk: "<seconds> <data>"; exit 1 on no chunk
"""
import sys
import time
import urllib.request

start = time.monotonic()
got = 0
with urllib.request.urlopen(sys.argv[1], timeout=400) as response:
    for raw in response:
        line = raw.decode().strip()
        if line.startswith("data:"):
            got += 1
            print(f"{time.monotonic() - start:.2f} {line[5:].strip()}", flush=True)
sys.exit(0 if got else 1)
