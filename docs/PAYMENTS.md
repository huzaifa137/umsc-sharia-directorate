# Payments (UMSC360 mobile money)

Every **new** application (Nikah, Divorce, Inheritance, Guardianship, Converts, Consultancy) must be paid for before it
is lodged. Only after the payment is confirmed is the record created, and only then does it enter its approval chain.
Edits never ask for payment.

## Install

    git apply umsc-payments.patch
    php artisan migrate
    php artisan config:clear

Add to `.env` (never commit this file; the repository is public):

    UMSC360_KEY=<the department key>

Make sure the scheduler runs (`* * * * * php artisan schedule:run`): `payments:reconcile` settles payments whose browser
was closed before the prompt was answered (UMSC360 has no webhook, so we poll).

## How it works

1. Officer reaches **Step 6, Review & submit** and presses **Pay UGX X & submit**.
2. A dialog asks for the payer's name and Airtel / MTN number; the server asks UMSC360 to send a mobile money prompt.
   The amount is read from **Payments > Fees** on the server, never from the browser.
3. The dialog polls every 5 seconds until the payment is `success` or `failed` (a prompt expires after ~6 minutes).
4. On success the form is posted with the payment reference. The controller **re-verifies the reference with UMSC360**,
   checks that it is this officer's, for this service, and unused, then atomically marks it used and creates the record.
5. If saving fails the payment is released, so the officer can retry without paying twice. If the page is closed after
   paying, the dialog offers the unused payment next time ("A payment is already waiting").

## Admin (Payments in the sidebar)

| Permission | What it allows |
| --- | --- |
| `payments.view` | wallet, collections list, withdrawals list |
| `payments.manage` | set the fee per service / switch payment off for a service |
| `payments.withdraw` | request withdrawals (also asks for the officer's password) |

The migration gives all three to the Director role only; re-assign in Roles & Privileges.
Fees are seeded at UGX 500 (the API minimum) so testing is cheap. Set the real fees under Payments > Fees.

## Not covered

* Bulk import creates records directly and does not take payment.
* Withdrawals are approved on the UMSC360 side; this app only requests them and shows their status.

## Test checklist

1. Payments > Fees: fee 500 for Nikah. Wallet card loads (proves the key works).
2. New Nikah application, fill all steps, **Pay UGX 500 & submit**, approve the prompt on a real MTN/Airtel phone.
3. Application is created, appears in the Approvals inbox; Payments > Collections shows the payment linked to its ID.
4. Decline / ignore a prompt: the dialog shows the reason and **Try again**; nothing is created.
5. Pay, then close the tab before submitting: reopen the form, press submit; "A payment is already waiting" appears.
6. Replay the same `payment_reference` for a second application: rejected with "already been used".
