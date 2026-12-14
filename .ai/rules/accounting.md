---
paths:
  - 'app/Actions/Accounting/**'
---

# Accounting

## Itemised payments out are read only with a personal permission
Raul, 30 Nov 2026: wages show in Bank outgoing. Single payments out (name, amount, reference) are shown only when User::canSeeItemisedBankOutgoing($organisation) is true: accounting view plus bank-outgoing-itemised.{org} given directly to the person. Never put that permission in a role or job position, and never check it with authTo/hasPermissionTo/hasRole, which follow borrowed permissions. Everyone else in accounting sees totals by category, with payee names removed on the server (ShowBankOutgoingDashboard::namedRows). Only group admins themselves give it (User::isGroupAdminThemselves: their own position, not borrowed and not a leave cover), and only they assign the group-admin position or change how group admins and holders sign in (User::refuseSignInTakeover). Any new screen, export or MCP tool listing outgoing bank lines needs the same check.

## Bank balances reach an AI assistant only through a personal permission per organisation
Raul, 14 Dec 2026 (HELP-5259). What the banks hold (bank_balances, and bank_connections.sync_data which keeps the last reading) is read by no SQL login: not the tiers, not unrestricted users, not claude_ro (config/mcp_sql_tiers.php: never, unrestricted_hidden_tables, credential_columns). Through MCP it is read only by bank-balances-tool, when User::canReadBankBalancesThroughAssistant($organisation) is true: accounting view plus bank-balances-assistant.{org} given directly to the person. Same rules as bank-outgoing-itemised: never in a role or job position, never checked with authTo/hasPermissionTo/hasRole (they follow borrowed permissions), given only by group admins themselves (UpdateUserItemisedBankOutgoing::bankBalancesAssistant, row on the user Permissions page). Not closed: bank_transactions_masked keeps every line's amount for those logins, so summing the lines of a bank whose whole history is in aiku gives about its balance; Raul decides whether that stays. The Cash and Cash flow screens stay on accounting view. Any new tool, export or table that carries bank balances needs the same check, and a new table goes in unrestricted_hidden_tables.
