"""
Scenario 1: Brute Force Login (No Rate Limiting)
=================================================
Sends 20 rapid login attempts with wrong passwords.
Attempt 10 uses the CORRECT password.

CURRENT:  All 20 go through (no blocking).
EXPECTED: After 5 wrong attempts → 429 Too Many Requests.

Run: python security/scenario_1_brute_force.py
"""

from config import BASE_URL, EMAIL, PASSWORD, VERIFY_SSL
import requests


def main():
    print("=" * 60)
    print("SCENARIO 1: Brute Force Login (No Rate Limiting)")
    print("=" * 60)
    print(f"Target: {BASE_URL}/login")
    print(f"Email:  {EMAIL}")
    print("Sending 20 rapid login attempts with wrong passwords...\n")

    for i in range(1, 21):
        if i == 10:
            password = PASSWORD
            label = "← CORRECT password"
        else:
            password = f"wrong_{i}"
            label = ""

        response = requests.post(f"{BASE_URL}/login", json={
            "email": EMAIL,
            "password": password,
        }, verify=VERIFY_SSL)

        status = response.status_code

        if status == 200:
            print(f"  Attempt {i:2d} → {status} ✅ SUCCESS {label}")
        elif status == 429:
            print(f"  Attempt {i:2d} → {status} 🛑 BLOCKED (rate limited)")
        else:
            print(f"  Attempt {i:2d} → {status} ❌ Failed {label}")

    print("\n📌 If all 20 went through → NO rate limiting (vulnerable!)")
    print("📌 If blocked after 5    → Rate limiting is working ✅")


if __name__ == "__main__":
    main()
