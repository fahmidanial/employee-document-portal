# Contoh bagaimana website tidak selamat:

## my own requirements
- python for scripting

## scenario_1_brute_force.py
1. Brute force login (unlimited password guesses-no rate limiting)
    - hacker dapat mencuba password tanpa had jika endpoint berkaitan tidak mempunyai rate limiting. Sebagai contoh hacker dapat mencuba password admin123, admin1234, admin12345 dan seterusnya tanpa dikenakan sekatan.

    - untuk test script boleh tukar username: admin@example.com dan password: password

    - perlu tambah rate limiting untuk endpoint login supaya hacker tidak dapat mencuba password tanpa had

## scenario_2_token_expiry.py
1. Token never expires
    - token bila logout dan login semula akan generate token baru.
    - contoh 
    ```
    localStorage.setItem('token', '53|2MqceYMERZnxsEodYwaXCrKvXGwp1jLzGYKSgIHIe1fbe5d0'); 
    localStorage.setItem('user', JSON.stringify({"id":1,"name":"Admin User","email":"admin@example.com","role":"admin","department_id":null}));
    ```
    - cara nak check token value dalam console

    ```
    localStorage.getItem('token')
    ```

    - perlu tambah token expiry date dalam token

## scenario_3_no_throttle.py
1. No API throttle (DDoS Protection)
    - hacker dapat request enpoint tanpa had dan boleh menyebabkan server down.

    - perlu tambah had jika terlalu banyak request dalam masa singkat

## scenario_4_data_leakage.py
1. Data Leakage (Profiling System)
    - hacker boleh guna maklumat yang bocor dari API response untuk profiling sistem kita dan rancang serangan.

    - contoh maklumat yang boleh dipelajari oleh hacker:

    | Leaked Field | What hacker learns |
    |---|---|
    | `created_at: 2026-02-14` | "System was set up on Feb 14" — probably new, may have weak security |
    | `email_verified_at: null` | "No email verification enabled" — can register fake accounts |
    | `updated_at` matches `created_at` | "Admin account was never updated" — probably still using default password |
    | Timestamp format | "This is a Laravel app" — can target known Laravel vulnerabilities |

    - perlu sembunyikan field yang tidak diperlukan oleh frontend (`email_verified_at`, `created_at`, `updated_at`)

    - 


    

