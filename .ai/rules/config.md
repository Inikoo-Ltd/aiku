---
paths:
  - config/mcp_sql_tiers.php
---

# Config

## Credential columns are listed once, for every SQL login
1 Dec 2026. A column that holds, or whose JSON can hold, passwords, keys or tokens goes in credential_columns. SyncMcpSqlRoles hides it from the tiers, from the login of unrestricted users, from other_read_only_logins and from credentials_only_logins. A new read only login of the database goes in one of those two lists. PostgreSQL cannot hide one key inside a JSON column, so hide the whole column: if SQL needs a harmless setting, add a view with only that setting, never a view that removes the keys. A test in McpTest catches column names that look like credentials, but not keys inside JSON or columns with other names: check the code that writes to the column. SELECT * fails on a table with hidden columns, so name the columns. After the deploy, check both logins with has_column_privilege, never by reading the values.

## users.settings is readable: never store a secret in it
2 Dec 2026. Raul needs full visibility of users, so users.settings left credential_columns once its only secret, the old Jira API token, was removed with the Jira import commands. Never write a password, key or token into users.settings again: put it in an encrypted column or config, and if one ever lands there, put the column back in credential_columns first.

## A table leaves a tier's globs through not_<tier>
23 Dec 2026. SyncMcpSqlRoles gives a tier every table its patterns match unless the table is in never or in the list named not_<tier> (not_base, not_procurement). To take a table out of a broad glob (supplier_* gave supplier_invoices to everybody who reads purchase orders), add it to not_<tier> and to the narrower tier that should read it (purchase_invoices: accounts, buyers, supply chain manager and administrators). Pay columns are in unrestricted_hidden_columns as well, because the unrestricted login is shared by the engineers.
