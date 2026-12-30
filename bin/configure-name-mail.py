#!/usr/bin/env python3
"""Configure authenticated SMTP for baby name links without printing credentials."""
from getpass import getpass
import os
from pathlib import Path
import re

path = Path(__file__).resolve().parent.parent / ".env.names-mail"
if path.exists():
    raise SystemExit("Existing .env.names-mail preserved. Edit it directly to change providers.")


def prompt(label, default="", secret=False):
    value = getpass(label) if secret else input(label).strip() or default
    if not value or "\n" in value or "\r" in value:
        raise SystemExit("All fields are required and must fit on one line.")
    return value


host = prompt("SMTP hostname (for example smtp.example.com): ")
if not re.fullmatch(r"[a-zA-Z0-9][a-zA-Z0-9.-]*", host):
    raise SystemExit("Enter only the SMTP hostname.")
port = prompt("SMTP port [587]: ", "587")
if not port.isdecimal() or not 1 <= int(port) <= 65535:
    raise SystemExit("Invalid port.")
security = "ssl" if int(port) == 465 else "tls"
sender = prompt("Verified sender email address: ")
if not re.fullmatch(r"[^@,;\s]+@[^@,;\s]+\.[^@,;\s]+", sender):
    raise SystemExit("Enter one valid sender address.")
settings = {
    "HOST": host,
    "PORT": port,
    "SECURITY": security,
    "FROM": sender,
    "USER": prompt("SMTP username: "),
    "PASSWORD": prompt("SMTP password or app password: ", secret=True),
}
with os.fdopen(os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600), "w") as stream:
    for key, value in settings.items():
        stream.write(f"MSC_NAMES_SMTP_{key}={value}\n")
print("Saved .env.names-mail. Run sh bin/shared-content.sh baby-name-mail to apply it.")
