#!/usr/bin/env bash
# Prints the addresses of the app and of Mailpit for the in-app browser. The browser blocks *.ddev.site,
# so it needs 127.0.0.1 with the host port, and the host port changes after each restart of DDEV.
set -euo pipefail
cd "$(git -C "$(dirname "$0")" rev-parse --show-toplevel)"
ddev describe -j | python3 -c '
import json, sys
ports = {p["exposed_port"]: p["host_port"] for p in json.load(sys.stdin)["raw"]["services"]["web"]["host_ports_mapping"]}
print("App:     http://127.0.0.1:" + ports["80"])
print("Mailpit: http://127.0.0.1:" + ports["8025"])
'
