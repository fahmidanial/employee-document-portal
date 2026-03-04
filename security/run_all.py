"""
Security Test Runner — Runs all 4 scenarios.
Run: python security/run_all.py

Or run individual scenarios:
  python security/scenario_1_brute_force.py
  python security/scenario_2_token_expiry.py
  python security/scenario_3_no_throttle.py
  python security/scenario_4_data_leakage.py

Configure credentials in: security/config.py
"""

from config import BASE_URL, EMAIL
from scenario_1_brute_force import main as run_scenario_1
from scenario_2_token_expiry import main as run_scenario_2
from scenario_3_no_throttle import main as run_scenario_3
from scenario_4_data_leakage import main as run_scenario_4


if __name__ == "__main__":
    print("🔒 Security Vulnerability Test")
    print(f"   Target: {BASE_URL}")
    print(f"   Email:  {EMAIL}")

    run_scenario_1()
    print()
    run_scenario_2()
    print()
    run_scenario_3()
    print()
    run_scenario_4()

    print("\n" + "=" * 60)
    print("ALL SCENARIOS COMPLETE")
    print("=" * 60)
