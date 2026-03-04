"""
Scenario 4: User Data Leakage
===============================
Checks what fields are exposed in the login response.

CURRENT:  Exposes email_verified_at, created_at, updated_at.
EXPECTED: Only id, name, email, role, department_id.

Run: python security/scenario_4_data_leakage.py
"""

from config import BASE_URL, EMAIL, PASSWORD, VERIFY_SSL
import requests


def main():
    print("=" * 60)
    print("SCENARIO 4: User Data Leakage")
    print("=" * 60)

    response = requests.post(f"{BASE_URL}/login", json={
        "email": EMAIL,
        "password": PASSWORD,
    }, verify=VERIFY_SSL)

    if response.status_code != 200:
        print(f"  ❌ Login failed: {response.status_code}")
        return

    user_data = response.json()["user"]

    print("  Fields returned in login response:\n")

    safe_fields = ["id", "name", "email", "role", "department_id"]
    risky_fields = ["email_verified_at", "created_at", "updated_at", "password", "remember_token"]

    for field in user_data:
        if field in risky_fields:
            print(f"    ⚠️  {field}: {user_data[field]}  ← SHOULD BE HIDDEN")
        elif field in safe_fields:
            print(f"    ✅  {field}: {user_data[field]}")
        else:
            print(f"    ❓  {field}: {user_data[field]}  ← Review if needed")

    leaked = [f for f in risky_fields if f in user_data]
    if leaked:
        print(f"\n📌 LEAKING {len(leaked)} unnecessary fields: {', '.join(leaked)}")
        print(f"📌 After fix, these fields will be hidden from API responses.")
    else:
        print(f"\n✅ No data leakage detected!")


if __name__ == "__main__":
    main()
