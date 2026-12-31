<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 11 Jul 2024 13:50:35 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

use App\Actions\CRM\Appointment\Json\GetAppointmentActionOptions;
use App\Actions\GoodsIn\StockDelivery\UI\IndexOpenAgentContainersOfPurchaseOrder;
use App\Actions\GoodsIn\StockDelivery\UI\IndexStockDeliveryAttachmentsJson;
use App\Actions\Procurement\PurchaseOrder\UI\IndexRecentPurchaseOrderTransactionUploads;
use App\Actions\Procurement\PurchaseOrder\UI\GetPurchaseOrderReferenceAvailability;
use App\Actions\Procurement\PartnerShoppingListItem\UI\IndexRecentPartnerShoppingListUploads;
use App\Actions\Helpers\Gallery\Json\IndexShopGalleryImages;
use App\Actions\Helpers\Video\GetVideoUploadStatus;
use App\Actions\Helpers\Video\GetHostedVideosForPicker;
use App\Actions\Helpers\Video\TranslateHostedVideoText;
use App\Actions\Helpers\Ticket\Json\GetRecentlyUpdatedTickets;
use App\Actions\UI\Grp\Json\GetLayoutBadges;
use App\Actions\UI\Grp\Json\GetLayoutOrganisationNavigation;
use App\Actions\Helpers\WritingQuality\CheckWritingQuality;
use App\Actions\Helpers\WritingQuality\PolishWriting;
use App\Actions\Web\Seo\Json\GetSeoAuditEstimate;
use App\Actions\Web\Seo\Json\GetSeoContentBrief;
use App\Actions\Web\Crawl\UI\GetCrawlLinkGraph;
use App\Actions\Web\Crawl\UI\GetCrawlUrlDetails;
use App\Actions\Web\Seo\Json\GetSeoKeywordHistory;
use App\Actions\Masters\MasterAsset\Json\GetMasterProductsByCodes;
use App\Actions\Masters\MasterAsset\Json\SuggestMasterFamilyIndexOrder;
use App\Actions\Masters\MasterProductCategory\Json\GetMasterProductCategoriesByCodes;
use App\Actions\Catalogue\ProductCategory\Json\GetProductCategoriesByCodes;
use App\Actions\Catalogue\Product\Json\GetProductsByCodes;
use App\Actions\Helpers\Ticket\Json\GetTicketChat;
use App\Actions\Helpers\Ticket\Json\GetSimilarTickets;
use App\Actions\Helpers\Ticket\Json\GetSimilarTicketsForDraft;
use App\Actions\Helpers\Ticket\Json\SearchTicketsToLink;
use App\Actions\Helpers\Ticket\Json\GetTicketControls;
use App\Actions\Helpers\Ticket\Json\GetTicketRow;
use App\Actions\Helpers\Ticket\Json\GetTicketPullRequest;
use App\Actions\Helpers\Ticket\Json\GetTicketQaQueue;
use App\Actions\Inventory\LocationOrgStock\HandleLowStockAuditLock;
use App\Actions\Catalogue\Product\Json\GetProductsIncludingNotForSaleInShop;
use App\Actions\Dispatching\BatchCode\Json\GetBatchCodes;
use App\Actions\Accounting\Payment\Json\GetRefundOriginalInvoicePayments;
use App\Actions\Accounting\Payment\RefundCustomerBalanceByApi;
use App\Actions\Accounting\PaymentAccount\Json\GetShopPaymentAccounts;
use App\Actions\Catalogue\Collection\Json\GetCollections;
use App\Actions\Catalogue\Collection\Json\GetCollectionsForWorkshop;
use App\Actions\Catalogue\Collection\Json\GetWebpagesInCollection;
use App\Actions\Catalogue\Product\Json\GetAllTradeUnitsInProduct;
use App\Actions\Catalogue\Product\Json\GetExternalProductTradeUnits;
use App\Actions\Catalogue\Product\Json\GetLastOrderedProducts;
use App\Actions\Catalogue\Product\Json\GetOrderProducts;
use App\Actions\Catalogue\Product\Json\GetOrderProductsForModification;
use App\Actions\Ordering\Order\Json\GetOrderServices;
use App\Actions\Catalogue\Product\Json\GetDiscontinuingProductsInFamily;
use App\Actions\Catalogue\Product\Json\GetProductsForBeefreeSearch;
use App\Actions\Comms\EmailTemplate\Json\GetDynamicBlockEmailTemplates;
use App\Actions\Catalogue\Product\Json\GetProductsForVolGrGift;
use App\Actions\Discounts\Offer\Json\GetVoucherCustomerListPreview;
use App\Actions\Catalogue\Product\Json\GetProductsInProductCategory;
use App\Actions\Catalogue\Product\Json\GetProductsInShop;
use App\Actions\Catalogue\Product\Json\GetProductAlternativesInWorkshop;
use App\Actions\Catalogue\Product\Json\GetProductTrendsInWorkshop;
use App\Actions\Catalogue\Product\Json\GetProductsInWorkshop;
use App\Actions\Catalogue\Product\Json\GetProductsNotAttachedToACollection;
use App\Actions\Catalogue\Product\Json\GetProductsWithNoWebpage;
use App\Actions\Catalogue\ProductCategory\Json\GetDepartmentAndSubDepartments;
use App\Actions\Catalogue\ProductCategory\Json\GetDepartments;
use App\Actions\Catalogue\ProductCategory\Json\GetDepartmentsInShop;
use App\Actions\Catalogue\ProductCategory\Json\GetFamilies;
use App\Actions\Catalogue\ProductCategory\Json\GetFamiliesComparisonDetail;
use App\Actions\Catalogue\ProductCategory\Json\GetFamiliesForComparisonOption;
use App\Actions\Catalogue\ProductCategory\Json\GetFamiliesInDepartmentInWorkshop;
use App\Actions\Catalogue\ProductCategory\Json\GetFamiliesInProductCategory;
use App\Actions\Catalogue\ProductCategory\Json\GetFamiliesInShop;
use App\Actions\Catalogue\ProductCategory\Json\GetFamiliesInWorkshop;
use App\Actions\Catalogue\ProductCategory\Json\GetFamilyDescriptionDataInWorkshop;
use App\Actions\Catalogue\ProductCategory\Json\GetFamiliesUnderDepartmentPage;
use App\Actions\Catalogue\ProductCategory\Json\GetProductCategoryFamilies;
use App\Actions\Catalogue\ProductCategory\Json\GetProductCategoryForRelatedWebBlock;
use App\Actions\Catalogue\ProductCategory\Json\GetSubDepartments;
use App\Actions\Catalogue\ProductCategory\Json\GetSubDepartmentsInShop;
use App\Actions\Catalogue\ProductCategory\Json\GetSubDepartmentsInWorkshop;
use App\Actions\Comms\EmailCopy\GetEmailCopy;
use App\Actions\Comms\EmailTemplate\GetEmailTemplateLayout;
use App\Actions\Comms\Mailshot\GetMailshotMergeTags;
use App\Actions\Comms\Mailshot\GetMailshotTemplate;
use App\Actions\Comms\Mailshot\GetMailshotUrls;
use App\Actions\Comms\Mailshot\SuggestMailshotCopy;
use App\Actions\Comms\OutboxHasSubscribers\Json\GetOutboxUsers;
use App\Actions\CRM\Customer\UI\GetProductsForPortfolioSelect;
use App\Actions\Dispatching\DeliveryNote\Json\GetDeliveryNoteValidForReturn;
use App\Actions\Dispatching\DeliveryNote\Json\GetMiniDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\Json\GetMiniDeliveryNoteShipments;
use App\Actions\Dispatching\PickingSession\Json\GetDeliveryNotesForPickingSession;
use App\Actions\Fulfilment\PalletReturnItem\PickPalletReturnItemByScan;
use App\Actions\Fulfilment\PickingSession\Json\GetPalletReturnsForPickingSession;
use App\Actions\Dispatching\DeliveryNoteItem\FetchSingleDeliveryNoteItem;
use App\Actions\Dispatching\DeliveryNote\SetScanToPickDeliveryNote;
use App\Actions\Dispatching\DeliveryNoteItem\FetchDeliveryNoteItemRow;
use App\Actions\Dispatching\DeliveryNoteItem\PackDeliveryNoteItemByScan;
use App\Actions\Dispatching\DeliveryNoteItem\PickDeliveryNoteItemByScan;
use App\Actions\Dispatching\PickingSession\Json\FetchPickingSessionItemRow;
use App\Actions\Dispatching\PickingSession\PackPickingSessionItemByScan;
use App\Actions\Dispatching\PickingSession\PickPickingSessionItemByScan;
use App\Actions\Dispatching\PickedBay\Json\ListAvailablePickedBays;
use App\Actions\Dispatching\Picking\Packer\Json\GetPackers;
use App\Actions\Dispatching\Picking\Picker\Json\GetPickers;
use App\Actions\Dispatching\Picking\Picker\Json\GetPickerUsers;
use App\Actions\Dispatching\Shipper\Json\GetShippers;
use App\Actions\Dispatching\Trolley\Json\ListAvailableTrolleys;
use App\Actions\Dispatching\Trolley\Json\ListUnavailableTrolleys;
use App\Actions\Catalogue\Shop\External\Faire\Json\GetFaireSkippedBadge;
use App\Actions\Dispatching\WaitingItems\Json\GetCrmReturnedBadge;
use App\Actions\Dispatching\WaitingItems\Json\GetCrmWaitingBadge;
use App\Actions\Dispatching\WaitingItems\Json\GetDispatchingWaitingBadge;
use App\Actions\Dropshipping\CustomerSalesChannel\Json\GetEbayProducts;
use App\Actions\Dropshipping\CustomerSalesChannel\Json\GetAllegroProducts;
use App\Actions\Dropshipping\CustomerSalesChannel\Json\GetWixProducts;
use App\Actions\Dropshipping\CustomerSalesChannel\Json\GetShopifyProducts;
use App\Actions\Dropshipping\CustomerSalesChannel\Json\GetTiktokProducts;
use App\Actions\Dropshipping\CustomerSalesChannel\Json\GetWooProducts;
use App\Actions\Fulfilment\Pallet\Json\GetFulfilmentCustomerStoringPallets;
use App\Actions\Fulfilment\PalletDelivery\Json\GetFulfilmentPhysicalGoods;
use App\Actions\Fulfilment\PalletDelivery\Json\GetFulfilmentServices;
use App\Actions\Fulfilment\PalletDelivery\UI\IndexRecentPalletDeliveryUploads;
use App\Actions\Fulfilment\PalletReturn\Json\GetPalletsInReturnPalletWholePallets;
use App\Actions\Fulfilment\StoredItem\Json\GetPalletAuditStoredItems;
use App\Actions\Goods\Ingredient\Json\ParseIngredientsList;
use App\Actions\Goods\StockFamily\Json\GetStockFamilyTimeSeriesOrganisations;
use App\Actions\Goods\TradeUnit\UI\GetTradeUnitsForTradeUnitFamily;
use App\Actions\Helpers\Address\GetGeocode;
use App\Actions\Helpers\Brand\Json\GetBrands;
use App\Actions\Helpers\Brand\Json\GetGrpBrands;
use App\Actions\Helpers\Tag\Json\GetGrpTags;
use App\Actions\Helpers\Tag\UI\IndexTags;
use App\Actions\Production\ArtefactDepartment\UI\IndexArtefactDepartments;
use App\Actions\Production\Artefact\GetArtefactDevelopmentProposal;
use App\Actions\Production\Artefact\UI\IndexArtefacts;
use App\Actions\Production\ArtefactFamily\UI\IndexArtefactFamilies;
use App\Actions\Production\ManufactureTask\Json\GetManufactureTasks;
use App\Actions\Production\ManufactureTaskSession\Json\GetManufactureTaskSessionMoveTargets;
use App\Actions\Production\ManufactureTaskSession\Json\GetMissedManufactureTaskSessionSteps;
use App\Actions\Production\RawMaterial\Json\GetRawMaterials;
use App\Actions\Helpers\TimeZone\Json\IndexTimeZones;
use App\Actions\Inventory\OrgStock\Json\FetchOrgStockLabelOptions;
use App\Actions\Inventory\OrgStock\Json\FetchOrgStockStocksManagement;
use App\Actions\Inventory\OrgStock\Json\GetOrgStocks;
use App\Actions\Production\MaterialRequest\Json\GetProductionMaterialOrgStockOptions;
use App\Actions\Procurement\OrgSupplierProducts\Json\GetOrgSupplierProductMinimumOrders;
use App\Actions\Procurement\OrgSupplierProducts\Json\GetOrgSupplierProducts;
use App\Actions\SupplyChain\SupplierChangeRequest\Json\GetSupplierChangeRequestPreview;
use App\Actions\SupplyChain\SupplierChangeRequest\Json\GetSupplierChangeRequestProgress;
use App\Actions\SupplyChain\SupplierProduct\Json\GetSupplierProductsToCopy;
use App\Actions\SupplyChain\SupplierProduct\Json\GetSupplierProductMoveTargets;
use App\Actions\SupplyChain\Supplier\Json\GetSuppliersRelationshipContactOptions;
use App\Actions\Procurement\OrgSupplier\Json\GetOrgSuppliers;
use App\Actions\Accounting\BankTransaction\Json\GetBankTransactionCustomerCandidates;
use App\Actions\Accounting\BankTransaction\Json\GetBankTransactionOrderCandidates;
use App\Actions\Inventory\OrgStock\Json\ScanSkoBarcode;
use App\Actions\Goods\Barcode\Json\GetNextFreeBarcode;
use App\Actions\Inventory\OrgStock\Json\GetOrgStocksInProduct;
use App\Actions\Masters\MasterAsset\CheckMasterAssetTradeUnitOrgStockExistence;
use App\Actions\Masters\MasterAsset\Json\GetMasterAssetsOpenOrdersAffectedByUnitsChange;
use App\Actions\Masters\MasterAsset\Json\GetPickFractional;
use App\Actions\Masters\MasterAsset\Json\GetRecommendedTradeUnits;
use App\Actions\Masters\MasterAsset\Json\GetTakenTradeUnits;
use App\Actions\Masters\MasterProductCategory\Json\GetMasterProductCategoryTimeSeriesOrganisations;
use App\Actions\CRM\Customer\Json\GetCustomersInShop;
use App\Actions\CRM\Prospect\Json\GetProspectByEmail;
use App\Actions\Dispatching\DeliveryNoteItem\FetchDeliveryNoteItemImage;
use App\Actions\Masters\MasterAsset\Json\GetMasterProductsPricingSales;
use App\Actions\Masters\MasterAsset\Json\PreviewMasterAssetsPricesFromList;
use App\Actions\Goods\Stock\JSON\ValidateStockTradeUnitChanges;
use App\Actions\Masters\MasterAsset\Json\GetMasterUpdatedBadge;
use App\Actions\Catalogue\Product\Json\GetProductsNeedReviewBadge;
use App\Actions\Masters\MasterAsset\Json\GetOrgStockPackingFixer;
use App\Actions\Masters\MasterAsset\Json\GetPriceRebelProducts;
use App\Actions\Masters\MasterAsset\Json\RedirectFromOrgStockCost;
use App\Actions\Masters\MasterCollection\UI\GetMasterCollections;
use App\Actions\Masters\MasterCollection\UI\GetMasterDepartments;
use App\Actions\Masters\MasterCollection\UI\GetMasterFamilies;
use App\Actions\Masters\MasterCollection\UI\GetMasterProductsNotAttachedToAMasterCollection;
use App\Actions\Masters\MasterCollection\UI\GetMasterSubDepartments;
use App\Actions\Masters\MasterProductCategory\Json\GetFamiliesInMasterProductCategory;
use App\Actions\Masters\MasterProductCategory\Json\GetShopsContentInMasterProductCategory;
use App\Actions\Masters\MasterProductCategory\Json\GetMasterDepartmentAndMasterSubDepartments;
use App\Actions\Ordering\Order\GetChargesInOrder;
use App\Actions\Ordering\Order\UI\IndexRecentOrderTransactionUploads;
use App\Actions\Procurement\PartnerShoppingListItem\UI\IndexPartnerShoppingListOrgStocks;
use App\Actions\Procurement\OrgPartner\UI\GetPartnerRescueLeftOut;
use App\Actions\Procurement\PurchaseOrder\UI\IndexPurchaseOrderOrgSupplierProducts;
use App\Actions\SysAdmin\Group\Json\GetAllTradeUnitsInGroup;
use App\Actions\SysAdmin\User\GetSupervisorUsers;
use App\Actions\Web\Announcement\UI\GetActiveAnnouncement;
use App\Actions\Web\Announcement\UI\GetAnnouncementTemplates;
use App\Actions\Web\Announcement\UI\GetIrisAnnouncements;
use App\Actions\Web\WebsiteDialog\UI\GetWebsiteDialogTemplates;
use App\Actions\Web\WebsiteDialog\UI\GetWebsiteDialogsForLinkSelect;
use App\Actions\Web\WebBlockType\GetWebBlockTypes;
use App\Actions\Helpers\Country\UI\GetAddressData;
use App\Actions\Web\WebLayoutTemplate\FetchWebLayoutTemplateDetail;
use App\Actions\Web\WebLayoutTemplate\IndexWebLayoutTemplates;
use App\Actions\Web\Webpage\Json\GetBlogAuthors;
use App\Actions\Web\Webpage\Json\GetBlogWebpages;
use App\Actions\Web\Webpage\Json\GetWebpageSnapshotsComparison;
use App\Actions\Web\Webpage\Json\GetBlogProductCarouselPreview;
use App\Actions\Web\Webpage\UI\GetWebpagesForWorkshopSelect;
use App\Actions\Web\Website\Analytics\GetLiveVisitorTrail;
use App\Actions\Web\Website\UI\Json\FetchFamilyDescriptionBlockLayout;
use App\Http\Middleware\EnsurePartnerIsManufacturingHub;
use Illuminate\Support\Facades\Route;
use App\Actions\Goods\ProductDevelopment\UI\GetTrialRunBrief;

Route::get('web-block-types', GetWebBlockTypes::class)->name('web-block-types.index');
Route::get('hosted-videos', GetHostedVideosForPicker::class)->name('hosted_videos.index');
Route::get('hosted-video/{hostedVideo:id}/translate', TranslateHostedVideoText::class)->name('hosted_video.translate');
Route::get('video-upload-status', GetVideoUploadStatus::class)->name('video_upload_status');
Route::get('seo-tracked-keyword/{seoTrackedKeyword:id}/history', GetSeoKeywordHistory::class)->name('seo_tracked_keyword.history');
Route::get('seo-content-brief/{seoContentBrief:id}', GetSeoContentBrief::class)->name('seo_content_brief.show');
Route::get('seo-site/{seoSite:id}/audit-estimate', GetSeoAuditEstimate::class)->name('seo_site.audit_estimate');
Route::get('crawl/{crawl:id}/url-details', GetCrawlUrlDetails::class)->name('crawl.url_details');
Route::get('crawl/{crawl:id}/link-graph', GetCrawlLinkGraph::class)->name('crawl.link_graph');
Route::get('countries-address-data', GetAddressData::class)->name('countries_address_data');
Route::get('announcement-templates', GetAnnouncementTemplates::class)->name('announcement_templates.index');
Route::get('{website}/active-announcements', GetActiveAnnouncement::class)->name('announcement_active.index');
Route::get('{website}/iris-announcements', GetIrisAnnouncements::class)->name('announcement_simulation.index');
Route::get('{website}/website-dialogs-for-link-select', GetWebsiteDialogsForLinkSelect::class)->name('website_dialogs.link_select');
Route::get('website-dialog-templates', GetWebsiteDialogTemplates::class)->name('website_dialog_templates.index');

Route::get('comms/outboxes/{outbox}/users', GetOutboxUsers::class)->name('outbox.users.index');

Route::get('fulfilment/{fulfilment}/supervisors', [GetSupervisorUsers::class, 'inFulfilment'])->name('fulfilment.supervisors.index');

Route::get('fulfilment/{fulfilment}/delivery/{scope}/services', [GetFulfilmentServices::class, 'inPalletDelivery'])->name('fulfilment.delivery.services.index');
Route::get('fulfilment/{fulfilment}/return/{scope}/services', [GetFulfilmentServices::class, 'inPalletReturn'])->name('fulfilment.return.services.index');
Route::get('fulfilment/{fulfilment}/recurring-bill/{scope}/services', [GetFulfilmentServices::class, 'inRecurringBill'])->name('fulfilment.recurring-bill.services.index');
Route::get('fulfilment/{fulfilment}/invoice/{scope}/services', [GetFulfilmentServices::class, 'inInvoice'])->name('fulfilment.invoice.services.index');

Route::get('fulfilment/{fulfilment}/delivery/{scope}/physical-goods', [GetFulfilmentPhysicalGoods::class, 'inPalletDelivery'])->name('fulfilment.delivery.physical-goods.index');
Route::get('fulfilment/{fulfilment}/return/{scope}/physical-goods', [GetFulfilmentPhysicalGoods::class, 'inPalletReturn'])->name('fulfilment.return.physical-goods.index');
Route::get('fulfilment/{fulfilment}/recurring-bill/{scope}/physical-goods', [GetFulfilmentPhysicalGoods::class, 'inRecurringBill'])->name('fulfilment.recurring-bill.physical-goods.index');
Route::get('fulfilment/{fulfilment}/invoice/{scope}/physical-goods', [GetFulfilmentPhysicalGoods::class, 'inInvoice'])->name('fulfilment.invoice.physical-goods.index');

Route::get('refund/{invoice:id}/original-invoice-payments', GetRefundOriginalInvoicePayments::class)->name('refund.show.original_invoice_payments.index');
Route::get('customer/{customer:id}/refund-balance-by-api', [RefundCustomerBalanceByApi::class, 'preview'])->name('customer.refund_balance_by_api.preview');

Route::get('pallet-return/{palletReturn}/pallets', GetPalletsInReturnPalletWholePallets::class)->name('pallet-return.pallets.index');

Route::get('fulfilment-customer/{fulfilmentCustomer}/storing-pallets', GetFulfilmentCustomerStoringPallets::class)->name('fulfilment-customer.storing-pallets.index');
Route::get('fulfilment-customer/{fulfilmentCustomer}/audit/{storedItemAudit}/stored-items', GetPalletAuditStoredItems::class)->name('fulfilment-customer.audit.stored-items.index');

Route::get('/mailshot/{mailshot:id}/merge-tags', GetMailshotMergeTags::class)->name('mailshot.merge-tags');

Route::get('email/dispatched-email/{dispatchedEmail:id}/copy', GetEmailCopy::class)->name('email.dispatched-email.copy');
Route::get('appointment/{appointment:id}/action-options', GetAppointmentActionOptions::class)->name('appointment.action_options')->withoutScopedBindings();
Route::get('shop/{shop}/payment-accounts', GetShopPaymentAccounts::class)->name('shop.payment-accounts');
Route::get('shop/{shop}/products-for-website-workshop', GetProductsInWorkshop::class)->name('shop.products_for_website_workshop');
Route::get('shop/{shop}/products', GetProductsInShop::class)->name('shop.products');
Route::get('shop/{shop}/products-including-not-for-sale', GetProductsIncludingNotForSaleInShop::class)->name('shop.products_including_not_for_sale');

Route::get('shop/{shop}/products-beefree-search', GetProductsForBeefreeSearch::class)->name('shop.products_beefree_search');
Route::get('shop/{shop}/dynamic-block-email-templates', GetDynamicBlockEmailTemplates::class)->name('shop.dynamic_block_email_templates');
Route::get('shop/{shop}/gallery/logos', [IndexShopGalleryImages::class, 'logos'])->name('shop.gallery.logos');
Route::get('shop/{shop}/gallery/catalogue', [IndexShopGalleryImages::class, 'catalogue'])->name('shop.gallery.catalogue');
Route::get('shop/{shop:id}/products-for-vol-gr-gift', GetProductsForVolGrGift::class)->name('shop.products_for_vol_gr_gift');
Route::get('shop/{shop:id}/voucher-customer-list-preview', GetVoucherCustomerListPreview::class)->name('shop.voucher_customer_list_preview');

Route::get('shop/{shop}/department-and-sub-departments', GetDepartmentAndSubDepartments::class)->name('shop.department_and_sub_departments');

Route::get('shop/{shop}/website/{website}/blog-webpages', GetBlogWebpages::class)->name('shop.website.blog_webpages');
Route::get('shop/{shop}/blog-authors', GetBlogAuthors::class)->name('shop.blog_authors');
Route::get('shop/{shop:id}/families', GetFamiliesInShop::class)->name('shop.families');
Route::get('shop/{shop}/departments', GetDepartmentsInShop::class)->name('shop.departments');
Route::get('shop/{shop:id}/sub-departments', GetSubDepartmentsInShop::class)->name('shop.sub_departments');
Route::get('shop/{shop:id}/products-no-webpage', GetProductsWithNoWebpage::class)->name('shop.products.no-webpage');

Route::get('shop/{shop}/families-for-related-web-blocks', [GetProductCategoryForRelatedWebBlock::class, 'onlyFamily'])->name('shop.families.for_related_web_block');
Route::get('shop/{shop}/departments-for-related-web-blocks', [GetProductCategoryForRelatedWebBlock::class, 'onlyDepartment'])->name('shop.departments.for_related_web_block');
Route::get('shop/{shop}/sub-departments-for-related-web-blocks', [GetProductCategoryForRelatedWebBlock::class, 'onlySubDepartment'])->name('shop.sub_departments.for_related_web_block');

Route::get('shop/{shop}/catalogue/{productCategory}/families', GetProductCategoryFamilies::class)->name('shop.catalogue.departments.families');
Route::get('shop/{shop:id}/catalogue/collection/{collection:id}/products', GetProductsNotAttachedToACollection::class)->name('shop.products.not_attached_to_collection')->withoutScopedBindings();
Route::get('shop/{shop}/catalogue/{scope}/departments', GetDepartments::class)->name('shop.catalogue.departments');
Route::get('shop/{shop}/catalogue/{scope}/sub-departments', GetSubDepartments::class)->name('shop.catalogue.sub-departments');
Route::get('shop/{shop}/catalogue/collection/{scope}/families', GetFamilies::class)->name('shop.catalogue.families');
Route::get('shop/{shop}/catalogue/{scope}/collections', GetCollections::class)->name('shop.catalogue.collections');
Route::get('shop/{shop}/catalogue/{scope}/collections/in-product-categories', [GetCollections::class, 'inProductCategory'])->name('shop.catalogue.collections.in-product-category');
Route::get('shop/{shop:id}/catalogue/{scope:id}/collections/in-collection', [GetCollections::class, 'inCollection'])->name('shop.catalogue.collections.in-collection')->withoutScopedBindings();

Route::get('organisation/{organisation}/employees/packers', GetPackers::class)->name('employees.packers');
Route::get('organisation/{organisation}/employees/pickers', GetPickers::class)->name('employees.pickers');
Route::get('organisation/{organisation}/employees/picker-users', GetPickerUsers::class)->name('employees.picker_users');

Route::get('product-category/{productCategory}/families', GetFamiliesInProductCategory::class)->name('product_category.families.index');
Route::get('product-category/{productCategory:id}/products-by-codes', GetProductsByCodes::class)->name('product_category.products_by_codes')->withoutScopedBindings();
Route::get('shop/{shop:id}/products-by-codes', [GetProductsByCodes::class, 'inShopController'])->name('shop.products_by_codes')->withoutScopedBindings();
Route::get('shop/{shop:id}/product-categories-by-codes', GetProductCategoriesByCodes::class)->name('shop.product_categories_by_codes')->withoutScopedBindings();
Route::get('master-product-category/{masterProductCategory}/families', GetFamiliesInMasterProductCategory::class)->name('master_product_category.families.index');
Route::get('master-product-category/{masterProductCategory:id}/products-by-codes', GetMasterProductsByCodes::class)->name('master_product_category.products_by_codes')->withoutScopedBindings();
Route::get('master-product-category/{masterProductCategory:id}/suggest-index-order', SuggestMasterFamilyIndexOrder::class)->name('master_product_category.suggest_index_order')->middleware('throttle:10,1')->withoutScopedBindings();
Route::get('master-shop/{masterShop:id}/products-by-codes', [GetMasterProductsByCodes::class, 'inMasterShopController'])->name('master_shop.products_by_codes')->withoutScopedBindings();
Route::get('master-shop/{masterShop:id}/product-categories-by-codes', GetMasterProductCategoriesByCodes::class)->name('master_shop.product_categories_by_codes')->withoutScopedBindings();
Route::get('master-product-category/{masterProductCategory:id}/shops-content', GetShopsContentInMasterProductCategory::class)->name('master_product_category.shops_content.index')->withoutScopedBindings();
Route::get('org-partner/{orgPartner:id}/rescue-left-out', GetPartnerRescueLeftOut::class)->name('org_partner.rescue_left_out');
Route::get('org-partner/{orgPartner}/shopping-list-org-stocks', IndexPartnerShoppingListOrgStocks::class)->name('org_partner.shopping_list_org_stocks')->middleware(EnsurePartnerIsManufacturingHub::class);
Route::get('org-supplier/{orgSupplier}/purchase-order/{purchaseOrder}/org-supplier-products', [IndexPurchaseOrderOrgSupplierProducts::class, 'inOrgSupplier'])->name('org-supplier.org-supplier-products');
Route::get('org-partner/{orgPartner}/purchase-order/{purchaseOrder}/org-stocks', [IndexPurchaseOrderOrgSupplierProducts::class, 'inOrgPartner'])->name('org-partner.purchase-order-org-stocks');
Route::get('purchase-order-transaction-recent-uploads/{purchaseOrder:id}', IndexRecentPurchaseOrderTransactionUploads::class)->name('purchase_order.transaction.recent_uploads');
Route::get('purchase-order/{purchaseOrder:id}/reference-availability', GetPurchaseOrderReferenceAvailability::class)->name('purchase_order.reference_availability');
Route::get('purchase-order/{purchaseOrder:id}/open-agent-containers', IndexOpenAgentContainersOfPurchaseOrder::class)->name('purchase_order.open_agent_containers');
Route::get('stock-delivery/{stockDelivery:id}/attachments', IndexStockDeliveryAttachmentsJson::class)->name('stock_delivery.attachments');
Route::get('partner-shopping-list-recent-uploads/{orgPartner:id}', IndexRecentPartnerShoppingListUploads::class)->name('org_partner.shopping_list.recent_uploads');

Route::get('website/{website:id}/live-visitors/{sessionId}/trail', GetLiveVisitorTrail::class)->name('website.live_visitor_trail')->where('sessionId', '[A-Za-z0-9_-]+');

Route::get('delivery-recent-uploads/{palletDelivery:id}', IndexRecentPalletDeliveryUploads::class)->name('pallet_delivery.recent_uploads');
Route::get('order-transaction-recent-uploads/{order:id}', IndexRecentOrderTransactionUploads::class)->name('order.transaction.recent_uploads');

Route::get('order/{order:id}/products', GetOrderProducts::class)->name('order.products');
Route::get('order/{order:id}/services', GetOrderServices::class)->name('order.services');
Route::get('order/{order:id}/products-for-modify', GetOrderProductsForModification::class)->name('order.products_for_modify');
Route::get('organisation/{organisation}/shippers', GetShippers::class)->name('shippers.index');
Route::get('delivery-note/{deliveryNote:id}/shippers', [GetShippers::class, 'inDeliveryNote'])->name('delivery_note.shippers.index');
Route::middleware(App\Http\Middleware\EnsurePrintStationsAreAvailable::class)->group(function () {
    Route::get('warehouse/{warehouse:id}/packing-bench-printers', App\Actions\Dispatching\PackingBench\Json\GetPackingBenchPrinterStates::class)->name('warehouse.packing_bench_printers');
    Route::get('print-stations/mine', App\Actions\Dispatching\PrintStation\Json\GetMyPrintStations::class)->name('print_stations.mine');
    Route::get('print-stations/{printStation:id}', App\Actions\Dispatching\PrintStation\Json\GetPrintStationConnection::class)->name('print_stations.connection');
    Route::get('print-station-jobs/{printStationJob:id}', App\Actions\Dispatching\PrintStation\Json\GetPrintStationJobOutcome::class)->name('print_station_jobs.outcome');
});
Route::get('organisation/{organisation:id}/org-stocks', GetOrgStocks::class)->name('org_stocks.index');
Route::get('organisation/{organisation}/org-suppliers', GetOrgSuppliers::class)->name('org_suppliers.index');
Route::get('organisation/{organisation:id}/bank-payee-link-options', App\Actions\Accounting\BankPayee\Json\GetBankPayeeLinkOptions::class)->name('bank_payee.link_options');
Route::get('organisation/{organisation:id}/bank-transaction/{bankTransaction:id}/order-candidates', GetBankTransactionOrderCandidates::class)->name('bank_transaction.order_candidates')->withoutScopedBindings();
Route::get('organisation/{organisation:id}/bank-transaction/{bankTransaction:id}/customer-candidates', GetBankTransactionCustomerCandidates::class)->name('bank_transaction.customer_candidates')->withoutScopedBindings();
Route::get('organisation/{organisation:id}/shop/{shop:id}/bank-transaction/{bankTransaction:id}/order-candidates', [GetBankTransactionOrderCandidates::class, 'inShop'])->name('shop.bank_transaction.order_candidates')->withoutScopedBindings();
Route::get('organisation/{organisation:id}/shop/{shop:id}/bank-transaction/{bankTransaction:id}/customer-candidates', [GetBankTransactionCustomerCandidates::class, 'inShop'])->name('shop.bank_transaction.customer_candidates')->withoutScopedBindings();
Route::get('organisation/{organisation}/org-supplier-products', GetOrgSupplierProducts::class)->name('org_supplier_products.index');
Route::get('organisation/{organisation:id}/supplier/{supplier:id}/copy-from', GetSupplierProductsToCopy::class)->name('supplier.supplier_products_to_copy')->withoutScopedBindings();
Route::get('supplier/{supplier:id}/copy-from', [GetSupplierProductsToCopy::class, 'inGroup'])->name('supplier.supplier_products_to_copy_in_group');
Route::get('agent/{agent:id}/supplier-products/move-targets', GetSupplierProductMoveTargets::class)->name('agent.supplier_products.move_targets');
Route::get('suppliers/relationship-contact-options', GetSuppliersRelationshipContactOptions::class)->name('suppliers.relationship_contact_options');
Route::get('supplier-change-request/{supplierChangeRequest:id}/preview', GetSupplierChangeRequestPreview::class)->name('supplier_change_request.preview');
Route::get('supplier-change-request/{supplierChangeRequest:id}/progress', GetSupplierChangeRequestProgress::class)->name('supplier_change_request.progress');
Route::get('org-supplier-product/{orgSupplierProduct:id}/minimum-orders', GetOrgSupplierProductMinimumOrders::class)->name('org_supplier_product.minimum_orders');
Route::get('organisation/{organisation:id}/org-stock/{orgStock:id}/batch-codes', GetBatchCodes::class)->name('org_stock.batch_codes.index');
Route::get('barcodes/next-free', GetNextFreeBarcode::class)->name('barcodes.next_free');
Route::get('warehouse/{warehouse}/scan-sko-barcode', ScanSkoBarcode::class)->name('warehouse.scan_sko_barcode');
Route::get('warehouse/{warehouse}/org-stock/{orgStock:id}/stocks-management', FetchOrgStockStocksManagement::class)->name('warehouse.org_stock.stocks_management')->withoutScopedBindings();
Route::get('warehouse/{warehouse}/org-stock/{orgStock:id}/label-options', FetchOrgStockLabelOptions::class)->name('warehouse.org_stock.label_options')->withoutScopedBindings();

Route::get('trade-units/{tradeUnit}/tags', [IndexTags::class, 'inTradeUnit'])->name('trade_units.tags.index');
Route::get('artefacts/{artefact:id}/tags', [IndexTags::class, 'inArtefact'])->name('artefacts.tags.index');
Route::get('production/{production:id}/artefact-departments', [IndexArtefactDepartments::class, 'inJson'])->name('production.artefact_departments.index');
Route::get('production/{production:id}/artefact-families', [IndexArtefactFamilies::class, 'inJson'])->name('production.artefact_families.index');
Route::get('production/{production:id}/artefacts', [IndexArtefacts::class, 'inJson'])->name('production.artefacts.index');
Route::get('artefact/{artefact:id}/development-proposal', GetArtefactDevelopmentProposal::class)->name('artefact.development_proposal')->withoutScopedBindings();
Route::get('production/{production:id}/manufacture-tasks', GetManufactureTasks::class)->name('production.manufacture_tasks.index');
Route::get('production/{production:id}/raw-materials', GetRawMaterials::class)->name('production.raw_materials.index');
Route::get('production/{production:id}/material-org-stocks', GetProductionMaterialOrgStockOptions::class)->name('production.material_org_stocks.index');
Route::get('production/job-order/{jobOrder:id}/trial-run-brief', GetTrialRunBrief::class)->name('production.job_order.trial_run_brief');
Route::get('manufacture-task-session/{manufactureTaskSession:id}/move-targets', GetManufactureTaskSessionMoveTargets::class)->name('manufacture_task_session.move_targets');
Route::get('production/{production:id}/missed-session-steps', GetMissedManufactureTaskSessionSteps::class)->name('production.missed_session_steps');
Route::get('brands', GetBrands::class)->name('brands.index');

Route::get('workshop/department/{department}/sub-departments', GetSubDepartmentsInWorkshop::class)->name('workshop.sub_departments.index');
Route::get('workshop/department/{department}/families', GetFamiliesInDepartmentInWorkshop::class)->name('workshop.families_under_department.index');
Route::get('workshop/sub-department/{subDepartment}/families', GetFamiliesInWorkshop::class)->name('workshop.families.index');
Route::get('workshop/family/{family}/description-data', GetFamilyDescriptionDataInWorkshop::class)->name('workshop.family_description_data');

Route::get('workshop/product-category/{productCategory:id}/products', GetProductsInProductCategory::class)->name('product_category.products.index');
Route::get('product-category/{productCategory:id}/discontinuing-products', GetDiscontinuingProductsInFamily::class)->name('product_category.discontinuing_products.index');

Route::get('workshop/product-category/{productCategory}/collections', GetCollectionsForWorkshop::class)->name('product_category.collections.index');

Route::get('workshop/{website}/{webBlockType:slug}', FetchFamilyDescriptionBlockLayout::class)->name('workshop.fetch_descriptions_layout')->withoutScopedBindings();

Route::get('/shops/{shop}/webpages', [GetWebpagesInCollection::class, 'inShop'])->name('webpages.index');
Route::get('/shops/{shop}/webpages/active', [GetWebpagesInCollection::class, 'inShopActive'])->name('active_webpages.index');
Route::post('/shops/{shop}/webpages/active-with-exclusion', [GetWebpagesInCollection::class, 'inShopActiveWithExclusion'])->name('active_webpages.with_exclusion.index');

Route::get('/product/{product:id}/org-stocks', GetOrgStocksInProduct::class)->name('product.org_stocks.index');

Route::get('tags', GetGrpTags::class)->name('tags.index');
Route::get('brands', GetGrpBrands::class)->name('brands.index');

Route::get('products-for-portfolio-select/{customerSalesChannel:id}', GetProductsForPortfolioSelect::class)->name('products_for_portfolio_select');

Route::get('mini-delivery-note/{deliveryNote:id}', GetMiniDeliveryNote::class)->name('mini_delivery_note');
Route::get('mini-delivery-note-shipments/{deliveryNote:id}', GetMiniDeliveryNoteShipments::class)->name('mini_delivery_note_shipments');

Route::get('picking-session/{pickingSession:id}/delivery-notes', GetDeliveryNotesForPickingSession::class)->name('picking_session.delivery_notes.index');
Route::get('picking-session/{pickingSession:id}/item-row', FetchPickingSessionItemRow::class)->name('picking_session_item_row');
Route::post('picking-session/{pickingSession:id}/pack-by-scan', PackPickingSessionItemByScan::class)->name('picking_session.pack_by_scan');
Route::post('picking-session/{pickingSession:id}/pick-by-scan', PickPickingSessionItemByScan::class)->name('picking_session.pick_by_scan');
Route::get('picking-session/{pickingSession:id}/pallet-returns', GetPalletReturnsForPickingSession::class)->name('picking_session.pallet_returns.index');

Route::get('delivery-note-item/{deliveryNoteItem:id}', FetchSingleDeliveryNoteItem::class)->name('fetch_single_delivery_note_item');
Route::get('delivery-note-item/{deliveryNoteItem:id}/row', FetchDeliveryNoteItemRow::class)->name('delivery_note_item_row');
Route::get('delivery-note-item/{deliveryNoteItem:id}/image', FetchDeliveryNoteItemImage::class)->name('fetch_single_delivery_note_item.image');
Route::post('delivery-note/{deliveryNote:id}/pack-by-scan', PackDeliveryNoteItemByScan::class)->name('delivery_note.pack_by_scan');
Route::post('delivery-note/{deliveryNote:id}/pick-by-scan', PickDeliveryNoteItemByScan::class)->name('delivery_note.pick_by_scan');
Route::patch('delivery-note/{deliveryNote:id}/scan-to-pick', SetScanToPickDeliveryNote::class)->name('delivery_note.set_scan_to_pick');
Route::post('pallet-return/{palletReturn:id}/pick-by-scan', PickPalletReturnItemByScan::class)->name('pallet_return.pick_by_scan');

Route::get('customer/{customer}/tags', [IndexTags::class, 'inCustomer'])->name('customer.tags.index');
Route::get('shop/{shop:id}/customers', GetCustomersInShop::class)->name('shop.customers');
Route::get('shop/{shop:id}/prospect-by-email', GetProspectByEmail::class)->name('shop.prospect_by_email');
Route::get('customer-sales-channel/{customerSalesChannel:id}/shopify-products', GetShopifyProducts::class)->name('dropshipping.customer_sales_channel.shopify_products');
Route::get('customer-sales-channel/{customerSalesChannel:id}/woo-products', GetWooProducts::class)->name('dropshipping.customer_sales_channel.woo_products');
Route::get('customer-sales-channel/{customerSalesChannel:id}/ebay-products', GetEbayProducts::class)->name('dropshipping.customer_sales_channel.ebay_products');
Route::get('customer-sales-channel/{customerSalesChannel:id}/tiktok-products', GetTiktokProducts::class)->name('dropshipping.customer_sales_channel.tiktok_products');
Route::get('customer-sales-channel/{customerSalesChannel:id}/allegro-products', GetAllegroProducts::class)->name('dropshipping.customer_sales_channel.allegro_products');
Route::get('customer-sales-channel/{customerSalesChannel:id}/wix-products', GetWixProducts::class)->name('dropshipping.customer_sales_channel.wix_products');

Route::get('master-shop/{masterShop}/departments-and-sub-departments', GetMasterDepartmentAndMasterSubDepartments::class)->name('master_shop.master_departments_and_sub_departments');
Route::get('master-shop/{masterShop}/scopes/{scope}/departments', GetMasterDepartments::class)->name('master_shop.master_departments');
Route::get('master-shop/{masterShop}/scopes/{scope}/sub-departments', GetMasterSubDepartments::class)->name('master_shop.master_sub_departments');

Route::get('master-shop/{masterShop}/scopes/{scope}/families', GetMasterFamilies::class)->name('master_shop.master_families_not_attached_to_master_collection');
Route::get('master-shop/{masterShop}/scope/{scope}/collections', [GetMasterCollections::class, 'inMasterCollection'])->name('master_shop.master_collections_not_attached_to_master_collection');
Route::get('master-shop/{masterShop}/master-collection/{masterCollection}/products', GetMasterProductsNotAttachedToAMasterCollection::class)->name('master_shop.master_products_not_attached_to_master_collection');

Route::get('webpage/{webpage:id}/product-trends', GetProductTrendsInWorkshop::class)->name('webpage.product_trends.index')->withoutScopedBindings();
Route::get('webpage/{webpage:id}/snapshots-comparison', GetWebpageSnapshotsComparison::class)->name('webpage.snapshots_comparison')->withoutScopedBindings();
Route::get('webpage/{webpage:id}/blog-product-carousel-preview', GetBlogProductCarouselPreview::class)->name('webpage.blog_product_carousel_preview')->withoutScopedBindings();
Route::get('webpage/{webpage:id}/product-alternatives', GetProductAlternativesInWorkshop::class)->name('webpage.product_alternatives.index')->withoutScopedBindings();

Route::get('master-product-category/{masterProductCategory:id}/recommended-trade-units', GetRecommendedTradeUnits::class)->name('master-product-category.recommended-trade-units')->withoutScopedBindings();
Route::get('master-product-category/{masterProductCategory:id}/taken-trade-units', GetTakenTradeUnits::class)->name('master-product-category.taken-trade-units')->withoutScopedBindings();
Route::get('master-product-category/all-trade-units', GetAllTradeUnitsInGroup::class)->name('master_product_category.all_trade_units');
Route::get('master-product-category/{masterProductCategory:id}/time-series-organisations', GetMasterProductCategoryTimeSeriesOrganisations::class)->name('master_product_category.time_series_organisations')->withoutScopedBindings();
Route::get('stock-family/{stockFamily:id}/time-series-organisations', GetStockFamilyTimeSeriesOrganisations::class)->name('stock_family.time_series_organisations')->withoutScopedBindings();

Route::get('brand/{brand:id}/all-trade-units/', [GetAllTradeUnitsInGroup::class, 'inBrand'])->name('brand.all_trade_units');

Route::get('product/{product:id}/trade-units/all', GetAllTradeUnitsInProduct::class)->name('trade-units.all.under-product')->withoutScopedBindings();
Route::get('product/{product:id}/trade-units/recommended', [GetRecommendedTradeUnits::class, 'inExternal'])->name('trade-units.recommended.under-product')->withoutScopedBindings();

Route::get('master-families/{masterShop}/all-master-family', GetMasterFamilies::class)->name('master-family.all-master-family')->withoutScopedBindings();

Route::get('get-pick-fractional', GetPickFractional::class)->name('product.get-pick-fractional')->withoutScopedBindings();
Route::get('org-stock/{orgStock:id}/packing-fixer', GetOrgStockPackingFixer::class)->name('org_stock.packing_fixer');
Route::get('org-stock/{orgStock:id}/cost-source/{target}', RedirectFromOrgStockCost::class)->name('org_stock.cost_source')->whereIn('target', RedirectFromOrgStockCost::TARGETS);
Route::get('master-assets/open-orders-affected-by-units-change', GetMasterAssetsOpenOrdersAffectedByUnitsChange::class)->name('master_assets.open_orders_affected_by_units_change');

Route::post('{masterAsset:id}/get-price-rebels', GetPriceRebelProducts::class)->name('master_products.get_price_rebels')->withoutScopedBindings();
Route::post('master-product-category/{masterProductCategory:id}/pricing-sales', GetMasterProductsPricingSales::class)->name('master_product_category.pricing_sales')->withoutScopedBindings();
Route::post('master-shop/{masterShop}/pricing-sales', [GetMasterProductsPricingSales::class, 'inMasterShop'])->name('master_shop.pricing_sales')->withoutScopedBindings();
Route::post('master-product-category/{masterProductCategory:id}/prices-from-list/preview', PreviewMasterAssetsPricesFromList::class)->name('master_product_category.prices_from_list.preview')->withoutScopedBindings();
Route::post('master-shop/{masterShop}/prices-from-list/preview', [PreviewMasterAssetsPricesFromList::class, 'inMasterShop'])->name('master_shop.prices_from_list.preview')->withoutScopedBindings();

Route::get('trade-unit-family/{tradeUnitFamily}/trade-units', GetTradeUnitsForTradeUnitFamily::class)->name('trade_unit_family.trade_units')->withoutScopedBindings();

Route::get('timezones', IndexTimeZones::class)->name('timezones');

Route::get('product/{product}/trade-units', GetExternalProductTradeUnits::class)->name('product.external.trade-units-linked');
Route::post('master-product/{masterAsset}/check-org-stocks-existence', CheckMasterAssetTradeUnitOrgStockExistence::class)->name('master_product.check_org_stock_existence');

Route::get('mailshot/{mailshot:id}/template', GetMailshotTemplate::class)->name('mailshot.template');
Route::get('mailshot/{mailshot:id}/urls', GetMailshotUrls::class)->name('mailshot.urls');
Route::post('mailshot/{mailshot:id}/copy-suggestion', SuggestMailshotCopy::class)->name('mailshot.copy_suggestion');
Route::post('writing-quality/check', CheckWritingQuality::class)->name('writing_quality.check');
Route::post('writing-quality/polish', PolishWriting::class)->name('writing_quality.polish');
Route::get('email/templates/{emailTemplate:id}/layout', GetEmailTemplateLayout::class)->name('email_templates.layout');

Route::get('charges-in-order/{order:id}', GetChargesInOrder::class)->name('charges_in_order.index');
Route::get('product-category/{productCategory:id}/last-ordered-products', GetLastOrderedProducts::class)->name('product_category.last-ordered-products.index');

Route::get('location/geocode', GetGeocode::class)->name('get_geocode');

Route::get('{warehouse}/trolleys/list/', ListAvailableTrolleys::class)->name('available_trolleys.list');
Route::get('{warehouse}/trolleys/unavailable-list/', ListUnavailableTrolleys::class)->name('unavailable_trolleys.list');
Route::get('{warehouse}/picked-bays/list/', ListAvailablePickedBays::class)->name('picked_bays.list');

Route::get('{warehouse}/return/select-delivery-notes', GetDeliveryNoteValidForReturn::class)->name('delivery_note_valid_for_return');

Route::get('dispatching/waiting-badge', GetDispatchingWaitingBadge::class)->name('dispatching_waiting_badge');
Route::get('dispatching/crm-waiting-badge', GetCrmWaitingBadge::class)->name('crm_waiting_badge');
Route::get('shops/crm-return-badge', GetCrmReturnedBadge::class)->name('crm_return_badge');
Route::get('shops/master-updated-badge', GetMasterUpdatedBadge::class)->name('master_updated_badge');
Route::get('shops/faire-skipped-badge', GetFaireSkippedBadge::class)->name('faire_skipped_badge');
Route::get('shops/products-need-review-badge', GetProductsNeedReviewBadge::class)->name('products_need_review_badge');

Route::get('{website}/webpages-for-workshop-select', GetWebpagesForWorkshopSelect::class)->name('webpages_for_workshop_select');

// Families list under department page
Route::get('{productCategory}/family-under-department', GetFamiliesUnderDepartmentPage::class)->name('website.category.family_under_department');
// Families list for range comparison in Family Page Workshop
Route::get('{website}/{productCategory}/comparison-detail', [GetFamiliesComparisonDetail::class, 'inWebsite'])->name('website.category.comparison_detail');
Route::get('{website}/{productCategory}/comparison-option', [GetFamiliesForComparisonOption::class, 'inWebsite'])->name('website.category.comparison_option');

Route::post('ingredients/parse', ParseIngredientsList::class)->name('ingredients.parse');

Route::get('stock/{stock}/trade-unit-changes-impact', ValidateStockTradeUnitChanges::class)->name('stock.trade-unit-changes-impact');

Route::get('{webpage:id}/web-layout-templates/list', IndexWebLayoutTemplates::class)->name('template_layouts.index');
Route::get('{webpage:id}/web-layout-templates/{layoutTemplate:id}', FetchWebLayoutTemplateDetail::class)->name('template_layouts.detail')->withoutScopedBindings();

Route::post('warehouse/{warehouse}/low-stock-audit-lock', HandleLowStockAuditLock::class)->name('warehouse.low_stock_audit_lock')->withoutScopedBindings();

Route::get('tickets/qa-queue', GetTicketQaQueue::class)->name('ticket.qa_queue');
Route::get('tickets/recently-updated', GetRecentlyUpdatedTickets::class)->name('ticket.recently_updated');
Route::get('tickets/{ticket:id}/controls', GetTicketControls::class)->name('ticket.controls')->whereNumber('ticket');
Route::get('tickets/{ticket:id}/similar', GetSimilarTickets::class)->name('ticket.similar')->whereNumber('ticket');
Route::post('tickets/similar', GetSimilarTicketsForDraft::class)->name('ticket.similar_draft');
Route::get('tickets/search', [SearchTicketsToLink::class, 'inGroup'])->name('tickets.search');
Route::get('tickets/{ticket:id}/link-search', SearchTicketsToLink::class)->name('ticket.link_search')->whereNumber('ticket');
Route::get('tickets/{ticket:id}/row', GetTicketRow::class)->name('ticket.row')->whereNumber('ticket');
Route::get('tickets/{ticket:id}/pull-request', GetTicketPullRequest::class)->name('ticket.pull_request')->whereNumber('ticket');
Route::get('tickets/{ticket:id}/chat', GetTicketChat::class)->name('ticket.chat')->whereNumber('ticket');

Route::get('layout/badges', GetLayoutBadges::class)->name('layout.badges');
Route::get('layout/organisation-navigation/{organisation:slug}', GetLayoutOrganisationNavigation::class)->name('layout.organisation_navigation');
