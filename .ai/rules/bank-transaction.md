---
paths:
  - 'app/Actions/Accounting/BankTransaction/**'
---

# Bank Transaction

## A payer matched by the start of its name is never MATCHED
HELP-5017 (30 Nov 2026). UK banks cut the payer's name (12 or 18 characters: "ITM POWER UK LIMIT"), so MatchBankTransactions accepts a name that is the start of exactly one fulfilment customer's and of no customer of another shop. Such a line may only become already paid (hand payments explain it to the penny, no bank fee tolerance) or go to review: MATCHED lines are auto-paid, and part of a name must never move money. A payment recorded by hand explains one bank line only: lines name theirs in match_data.hand_payment_ids; older already paid lines have only invoice_ids, which account for every payment on those invoices.

## A settled order named in a reference is already paid only when its total or its bank payments explain the amount
PRE-164 (2 Dec 2026). Customers mistype order references, so a transfer naming an order that owes nothing may be another order's money (£1,570.43 filed on a paid £487.01 order of another customer). MatchBankTransactions files it ALREADY_PAID ('order already settled') only when the amount is the order's total or explainedByHandBankPayments matches it (cash on delivery orders are paid in full this way); otherwise it goes to REVIEW, where staff can put it on the right order. ALREADY_PAID lines are not actionable on the bank screens, so a wrong one strands the money.
