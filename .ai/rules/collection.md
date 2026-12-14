---
paths:
  - 'app/Actions/Catalogue/Collection/**'
---

# Collection

## Collection product website order starts on the master collection
HELP-5247 (Dec 2026). The order a collection webpage lists products under Recommended (its default sort, GetIrisProductsInCollection) is collection_has_models.position, then newest first. Master order lives in master_collection_product_positions (master_collection_id, master_asset_id, position), not on master_collection_has_models: master has no rows for products coming through its families, and adding them there would make SyncCollectionItemsFromMaster attach them to shops as direct. SyncCollectionProductsPositionFromMaster copies it to shop collections when the shop setting catalog.collection_product_order_follow_master (default true) is on; it runs after every ReorderMasterProductsInMasterCollection, at the end of SyncIndirectProductsToCollection, and when the setting is switched back on. While following, ReorderProductsInCollection refuses (403).
