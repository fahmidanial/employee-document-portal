"""
Scenario 3: No API Throttle (Abuse/DDoS)
==========================================
Sends 100 rapid API requests to see if any get blocked.

CURRENT:  All 100 go through (200 each).
EXPECTED: After 60 requests → 429 Too Many Requests.

Run: python security/scenario_3_no_throttle.py
"""

from config import BASE_URL, VERIFY_SSL, login
import requests


def main():
    print("=" * 60)
    print("SCENARIO 3: No API Throttle (DDoS Protection)")
    print("=" * 60)

    token = login()
    if not token:
        return

    headers = {
        "Authorization": f"Bearer {token}",
        "Accept": "application/json",
    }

    print("  Sending 100 rapid requests to /categories...\n")

    success_count = 0
    blocked_count = 0

    for i in range(1, 101):
        r = requests.get(f"{BASE_URL}/categories", headers=headers, verify=VERIFY_SSL)

        if r.status_code == 200:
            success_count += 1
        elif r.status_code == 429:
            blocked_count += 1

        if i % 10 == 0:
            print(f"  Request {i:3d} → {r.status_code}")

    print(f"\n  Results: {success_count} succeeded, {blocked_count} blocked")
    print(f"\n📌 If all 100 succeeded  → NO throttle (vulnerable to DDoS!)")
    print(f"📌 If blocked after ~60  → Throttle is working ✅")


if __name__ == "__main__":
    main()
