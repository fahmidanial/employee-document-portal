"""
Shared configuration for all security test scripts.
Edit the values below to match your environment.
"""

import requests
import urllib3

# Disable SSL warnings (Herd uses self-signed certificates)
urllib3.disable_warnings(urllib3.exceptions.InsecureRequestWarning)

# ============================================================
# CHANGE THESE TO MATCH YOUR ENVIRONMENT
# ============================================================
BASE_URL = "https://backend.test/api/v1"
EMAIL = "admin@example.com"
PASSWORD = "password"
VERIFY_SSL = False
# ============================================================


def login():
    """Helper: login and return the auth token."""
    response = requests.post(f"{BASE_URL}/login", json={
        "email": EMAIL,
        "password": PASSWORD,
    }, verify=VERIFY_SSL)

    if response.status_code != 200:
        print(f"  ❌ Login failed: {response.status_code}")
        print(f"     {response.text}")
        return None

    return response.json()["token"]
