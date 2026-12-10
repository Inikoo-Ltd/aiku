---
paths:
  - 'resources/js/Components/Showcases/**'
---

# Showcases

## Counts that link to lists go in the subNavigation, not showcase cards
A count that opens a list (suppliers, products, deliveries…) belongs in the page head's subNavigation row (number + label + leftIcon + route), like the Accounting dashboard pills, never as stat cards at the top of a showcase. Raul, 22 Nov 2026: all views are to be homologated this way; the agent showcase cards were removed and Deliveries moved into WithAgentSubNavigation.

## Showcase columns follow the content width, not the screen
10 Dec 2026: the Verba rail and left menu can take ~400px, so screen breakpoints (md/lg/2xl) squeezed the image + description card to ~180px. Catalogue showcases (Department, SubDepartment, Family, their Master versions, OrgStockFamily, TradeUnit) put `[container-type:inline-size]` on the grid's parent and switch columns with `[@container(min-width:44rem)]:` / `[@container(min-width:76rem)]:` (Tailwind 3.4 arbitrary variants, no plugin needed). The image column keeps a minmax(16–17rem) floor; the sales column is minmax(0,…). Use the same pattern for new showcase grids.
