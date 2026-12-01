---
paths:
  - 'app/Actions/Accounting/**'
---

# Accounting

## Itemised payments out are read only with a personal permission
Raul, 30 Nov 2026: wages show in Bank outgoing. Single payments out (name, amount, reference) are shown only when User::canSeeItemisedBankOutgoing($organisation) is true: accounting view plus bank-outgoing-itemised.{org} given directly to the person. Never put that permission in a role or job position, and never check it with authTo/hasPermissionTo/hasRole, which follow borrowed permissions. Everyone else in accounting sees totals by category, with payee names removed on the server (ShowBankOutgoingDashboard::namedRows). Only group admins themselves give it (User::isGroupAdminThemselves: their own position, not borrowed and not a leave cover), and only they assign the group-admin position or change how group admins and holders sign in (User::refuseSignInTakeover). Any new screen, export or MCP tool listing outgoing bank lines needs the same check.
