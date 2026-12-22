---
paths:
  - 'app/**'
---

# App

## Old code is deleted, never commented out
Raul, 21 Dec 2026: code that is no longer used is deleted, not turned into a comment. Git keeps the history, so nothing is lost and it can be read back with git log -S. That covers statements, array entries, routes, debug calls (dd, dump, print_r) and whole methods. A comment may explain in words why something is done, or carry a TODO with the reason. When you touch a file and find switched-off code in it, delete it. The same holds for routes, database and tests.
