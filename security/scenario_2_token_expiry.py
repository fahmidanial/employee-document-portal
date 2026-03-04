"""
Scenario 2: Token Never Expires
=================================
Creates a token and verifies it has no expiration.

CURRENT:  Token works forever — no expiration.
EXPECTED: Token should expire after 24 hours.

Run: python security/scenario_2_token_expiry.py
"""

from config import BASE_URL, VERIFY_SSL, login
import requests


def main():
    print("=" * 60)
    print("SCENARIO 2: Token Never Expires")
    print("=" * 60)

    token = login()
    if not token:
        return

    print(f"  Token obtained: {token}")

    # Use the token to access a protected endpoint
    response = requests.get(f"{BASE_URL}/user", headers={
        "Authorization": f"Bearer {token}",
        "Accept": "application/json",
    }, verify=VERIFY_SSL)

    print(f"  Token works now: {response.status_code}")
    print(f"\n📌 This token will work FOREVER — there's no expiration set.")
    print(f"📌 If someone steals it, they have permanent access!")
    print(f"📌 After fix, it will expire after 24 hours.")


if __name__ == "__main__":
    main()
