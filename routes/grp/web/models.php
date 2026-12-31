<?php

/*
 * Author: Jonathan Lopez Sanchez <jonathan@ancientwisdom.biz>
 * Created: Tue, 14 Mar 2023 10:25:11 Central European Standard Time, Malaga, Spain
 * Copyright (c) 2023, Inikoo LTD
 */

use App\Actions\CRM\Customer\Inserts\DeleteCustomerInsertFile;
use App\Actions\CRM\Customer\Inserts\DownloadCustomerInsertFile;
use App\Actions\CRM\Customer\Inserts\SetDefaultCustomerInsertFile;
use App\Actions\CRM\Customer\Inserts\StoreCustomerInsertFile;
use App\Actions\CRM\CustomerClaim\ApproveCustomerClaim;
use App\Actions\Inventory\PalletMovement\UpdatePalletLedgerSettings;
use App\Actions\Inventory\PalletMovement\StorePalletCount;
use App\Actions\Inventory\PalletMovement\StoreManualPalletMovement;
use App\Actions\CRM\CustomerClaim\RejectCustomerClaim;
use App\Actions\SupplyChain\SupplierAgreement\PublishSupplierAgreementVersion;
use App\Actions\SupplyChain\SupplierAgreement\StoreSupplierAgreementVersion;
use App\Actions\SupplyChain\SupplierAgreement\UpdateSupplierAgreementVersion;
use App\Actions\Goods\ProductDevelopment\MoveProductDevelopmentToNextStage;
use App\Actions\Goods\ProductDevelopment\StoreProductDevelopment;
use App\Actions\Goods\ProductDevelopment\StoreProductDevelopmentComment;
use App\Actions\Goods\ProductDevelopment\SyncProductDevelopmentMembers;
use App\Actions\Goods\ProductDevelopment\UpdateProductDevelopment;
use App\Actions\Goods\ProductDevelopment\UpdateProductDevelopmentItemBrief;
use App\Actions\Goods\ProductDevelopment\RemoveProductDevelopmentBriefFile;
use App\Actions\Goods\ProductDevelopment\RemoveProductDevelopmentPhoto;
use App\Actions\Goods\ProductDevelopment\Recipe\LinkProductDevelopmentComponentPurchaseOrder;
use App\Actions\Goods\ProductDevelopment\Recipe\UploadProductDevelopmentSamplePhotos;
use App\Actions\Goods\ProductDevelopment\Design\UploadProductDevelopmentPackagingSamplePhotos;
use App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentPackagingSample;
use App\Actions\Goods\ProductDevelopment\Design\CreateProductDevelopmentArtworkTradeUnit;
use App\Actions\Goods\ProductDevelopment\Design\SetProductDevelopmentArtworkPrice;
use App\Actions\Goods\ProductDevelopment\Design\SetProductDevelopmentDesignSectionSupplier;
use App\Actions\Goods\ProductDevelopment\Design\SetProductDevelopmentDesignSectionPrices;
use App\Actions\Goods\ProductDevelopment\Design\StoreProductDevelopmentDesignSectionPurchaseOrder;
use App\Actions\Goods\ProductDevelopment\Costing\ApproveProductDevelopmentCosting;
use App\Actions\Goods\ProductDevelopment\Costing\UpdateProductDevelopmentCosting;
use App\Actions\Goods\ProductDevelopment\UpdateProductDevelopmentChecklistItem;
use App\Actions\Goods\ProductDevelopment\UpdateProductDevelopmentItemSize;
use App\Actions\Goods\ProductDevelopment\UpdateProductDevelopmentChecklistItems;
use App\Actions\Goods\ProductDevelopment\UpdateProductDevelopmentItemOnLabel;
use App\Actions\Goods\ProductDevelopment\SetProductDevelopmentComplianceTemplate;
use App\Actions\Goods\ProductDevelopment\LinkProductDevelopmentSupplierProduct;
use App\Actions\Goods\ProductDevelopment\UpdateProductDevelopmentCommentStatus;
use App\Actions\Goods\ProductDevelopment\SignOffProductDevelopment;
use App\Actions\Goods\ProductDevelopment\TickProductDevelopmentReleaseCheck;
use App\Actions\Goods\ProductDevelopment\CancelProductDevelopment;
use App\Actions\Goods\ProductDevelopment\ChangeProductDevelopmentKind;
use App\Actions\Goods\ProductDevelopment\UploadProductDevelopmentFactoryPhoto;
use App\Actions\Goods\ProductDevelopment\RemindProductDevelopmentMembers;
use App\Actions\Goods\ProductDevelopment\LinkProductDevelopmentPurchaseOrder;
use App\Actions\Goods\ProductDevelopment\StoreProductDevelopmentPurchaseOrder;
use App\Actions\Goods\ProductDevelopment\Design\StoreProductDevelopmentDesignVersion;
use App\Actions\Goods\ProductDevelopment\Design\StoreProductDevelopmentDesignSection;
use App\Actions\Goods\ProductDevelopment\Design\UpdateProductDevelopmentDesignSection;
use App\Actions\Goods\ProductDevelopment\Design\DeleteProductDevelopmentDesignSection;
use App\Actions\Goods\ProductDevelopment\Design\UploadProductDevelopmentArtwork;
use App\Actions\Goods\ProductDevelopment\Design\StartProductDevelopmentArtworkInAiku;
use App\Actions\Goods\ProductDevelopment\Recipe\ApproveProductDevelopmentComponent;
use App\Actions\Goods\ProductDevelopment\Recipe\ConfirmProductDevelopmentComponentPurchase;
use App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentSampleJob;
use App\Actions\Goods\ProductDevelopment\Recipe\CancelProductDevelopmentSample;
use App\Actions\Goods\ProductDevelopment\Recipe\DeleteProductDevelopmentComponent;
use App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentComponent;
use App\Actions\Goods\ProductDevelopment\Recipe\SendProductDevelopmentPackagingToRecipe;
use App\Actions\Goods\ProductDevelopment\Recipe\UpdateProductDevelopmentComponent;
use App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample;
use App\Actions\Goods\ProductDevelopment\Recipe\SetProductDevelopmentSampleUnits;
use App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentSample;
use App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentFormulation;
use App\Actions\Goods\ProductDevelopment\Recipe\UpdateProductDevelopmentFormulation;
use App\Actions\Goods\ProductDevelopment\Recipe\DeleteProductDevelopmentFormulation;
use App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentFormulationArtefact;
use App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample;
use App\Actions\Goods\ProductDevelopment\Recipe\UpdateProductDevelopmentSample;
use App\Actions\Goods\ProductDevelopment\Design\CancelProductDevelopmentArtworkInAiku;
use App\Actions\Goods\ProductDevelopment\Design\UpdateProductDevelopmentArtworkLayout;
use App\Actions\Goods\ProductDevelopment\Design\SubmitProductDevelopmentArtwork;
use App\Actions\Goods\ProductDevelopment\Design\GiveProductDevelopmentArtworkComplianceOk;
use App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork;
use App\Actions\Goods\ProductDevelopment\Design\CheckProductDevelopmentArtworkWithAi;
use App\Actions\Goods\ProductDevelopment\Recipe\RecordTrialRunFormulation;
use App\Actions\Goods\ProductDevelopment\Json\TranslateProductDevelopmentLabel;
use App\Actions\Goods\ProductDevelopment\DeleteProductDevelopmentLabelTranslation;
use App\Actions\Goods\ProductDevelopment\Design\UpdateProductDevelopmentDesignVersion;
use App\Actions\Goods\ProductDevelopment\Design\UploadProductDevelopmentDesignImage;
use App\Actions\Goods\ProductDevelopment\Design\UploadProductDevelopmentDesignArtwork;
use App\Actions\Goods\ProductDevelopment\Design\SubmitProductDevelopmentDesignVersion;
use App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentDesignVersion;
use App\Actions\Goods\ProductDevelopment\UpdateProductDevelopmentStageDueDate;
use App\Actions\Goods\ProductDevelopment\UploadProductDevelopmentFiles;
use App\Http\Middleware\EnsureHubPartnerOrderFromShoppingList;
use App\Actions\SupplyChain\SupplierMailshot\SendSupplierMailshot;
use App\Actions\SupplyChain\SupplierMailshot\StoreSupplierMailshot;
use App\Actions\SupplyChain\StockDeliveryInvoice\StoreActualStockDeliveryInvoice;
use App\Actions\SupplyChain\AgentInvoice\ApproveAgentInvoiceCharges;
use App\Actions\SupplyChain\AgentPayment\DeleteAgentPayment;
use App\Actions\SupplyChain\AgentPayment\StoreAgentLedgerEntry;
use App\Actions\SupplyChain\AgentPayment\UpdateAgentLedgerEntry;
use App\Actions\SupplyChain\AgentPayment\StoreAgentPayment;
use App\Actions\SupplyChain\SupplierPayment\DeleteSupplierPayment;
use App\Actions\SupplyChain\SupplierPayment\StoreSupplierPayment;
use App\Actions\Accounting\CreditTransaction\DecreaseCreditTransactionCustomer;
use App\Actions\Accounting\Payment\RefundCustomerBalanceByApi;
use App\Http\Middleware\EnsureDeliveryNoteNotCancelled;
use App\Http\Middleware\EnsureNotHandledInAurora;
use App\Actions\Accounting\CreditTransaction\IncreaseCreditTransactionCustomer;
use App\Actions\Accounting\CreditTransaction\StoreCreditTransaction;
use App\Actions\Accounting\InvoiceCategory\UpdateInvoiceCategory;
use App\Actions\Accounting\OrgPaymentServiceProvider\StoreOrgPaymentServiceProvider;
use App\Actions\Accounting\OrgPaymentServiceProvider\StoreOrgPaymentServiceProviderAccount;
use App\Actions\Accounting\BankTransaction\DismissBankTransaction;
use App\Actions\Accounting\BankTransaction\PayBankTransactionToCustomerCredit;
use App\Actions\Accounting\BankTransaction\PayBankTransactionToOrder;
use App\Actions\Accounting\BankTransaction\RestoreBankTransaction;
use App\Actions\Accounting\Payment\CancelPayment;
use App\Actions\Accounting\PaymentAccount\StorePaymentAccount;
use App\Actions\Accounting\PaymentAccount\UpdatePaymentAccount;
use App\Actions\Accounting\PaymentAccountShop\UpdatePaymentAccountShop;
use App\Actions\Billables\Charge\DeleteCharge;
use App\Actions\Billables\Charge\UpdateCharge;
use App\Actions\Billables\Rental\StoreRental;
use App\Actions\Billables\Rental\UpdateRental;
use App\Actions\Billables\Service\StoreService;
use App\Actions\Billables\ShippingZone\StoreShippingZone;
use App\Actions\Billables\ShippingZone\UpdateShippingZone;
use App\Actions\Billables\ShippingZoneSchema\UpdateShippingZoneSchema;
use App\Actions\Chat\ChatSession\StartCustomerEmailChat;
use App\Actions\CRM\CustomerEmailTemplate\UpdateCustomerEmailTemplate;
use App\Actions\Catalogue\Collection\AttachCollectionToModel;
use App\Actions\Catalogue\Collection\AttachModelsToCollection;
use App\Actions\Catalogue\Collection\ReorderProductsInCollection;
use App\Actions\Catalogue\Collection\ReorderFamiliesInCollection;
use App\Actions\Catalogue\Collection\AttachMultipleParentsToACollection;
use App\Actions\Catalogue\Collection\DeleteCollection;
use App\Actions\Catalogue\Collection\DetachCollectionFromModel;
use App\Actions\Catalogue\Collection\DetachModelFromCollection;
use App\Actions\Catalogue\Collection\DisableCollection;
use App\Actions\Catalogue\Collection\EnableCollection;
use App\Actions\Catalogue\Collection\StoreCollection;
use App\Actions\Catalogue\Collection\UpdateCollection;
use App\Actions\Catalogue\Product\AttachImagesToProduct;
use App\Actions\Catalogue\Product\DeleteImagesFromProduct;
use App\Actions\Catalogue\Product\DeleteProduct;
use App\Actions\Catalogue\Product\MoveFamilyProductToOtherFamily;
use App\Actions\Catalogue\Product\KeepRetiredProductAsSeparate;
use App\Actions\Catalogue\Product\RetireProductIntoReplacement;
use App\Actions\Catalogue\Product\SetProductOffline;
use App\Actions\Catalogue\Product\StoreProduct;
use App\Actions\Catalogue\Product\SyncProductExclusiveCustomers;
use App\Actions\Catalogue\Product\SyncProductTradeUnitsToMasterAsset;
use App\Actions\Catalogue\Product\UI\HydrateProductImagesFromTradeUnits;
use App\Actions\Catalogue\Product\SetBulkProductsActive;
use App\Actions\Catalogue\Product\UpdateBulkProduct;
use App\Actions\Catalogue\Product\UpdateMultipleProductsFamily;
use App\Actions\Catalogue\Product\UpdateProduct;
use App\Actions\Catalogue\Product\UpdateProductImageAlt;
use App\Actions\Catalogue\Product\UpdateProductImages;
use App\Actions\Helpers\Video\ConvertVideoUpload;
use App\Actions\Helpers\Video\PublishHostedVideoOnWebsite;
use App\Actions\Helpers\Video\UpdateHostedVideo;
use App\Actions\Helpers\Video\CreateVideoUploadUrl;
use App\Actions\Catalogue\Product\UpdateProductIndex;
use App\Actions\Catalogue\Product\UpdateTradeUnitsForExternalProduct;
use App\Actions\Catalogue\Product\UploadImagesToProduct;
use App\Actions\Catalogue\ProductCategory\AttachFamiliesToDepartment;
use App\Actions\Catalogue\ProductCategory\AttachFamiliesToSubDepartment;
use App\Actions\Catalogue\ProductCategory\DeleteImageFromProductCategory;
use App\Actions\Catalogue\ProductCategory\DeleteProductCategory;
use App\Actions\Catalogue\ProductCategory\DetachFamilyToSubDepartment;
use App\Actions\Catalogue\ProductCategory\RehydrateChildProductImages;
use App\Actions\Catalogue\ProductCategory\RelatedProductCategories\SyncProductCategoryRelatedProductCategories;
use App\Actions\Catalogue\ProductCategory\RelatedProducts\SyncProductCategoryRelatedProducts;
use App\Actions\SysAdmin\McpChange\RevertMcpChange;
use App\Actions\Catalogue\ProductCategory\StoreProductCategory;
use App\Actions\Catalogue\ProductCategory\StoreSubDepartment;
use App\Actions\Catalogue\ProductCategory\UpdateProductCategory;
use App\Actions\Catalogue\ProductCategory\UpdateProductCategoryImages;
use App\Actions\Catalogue\ProductCategory\UploadImagesToProductCategory;
use App\Actions\Catalogue\Shop\External\Shopify\ConnectShopifyExternalShop;
use App\Actions\Catalogue\Shop\StoreExternalShop;
use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\Catalogue\Shop\SalesTarget\UpdateShopSalesTarget;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\CRM\TrafficSourceCampaign\GoogleAds\StoreGoogleAdsAd;
use App\Actions\CRM\TrafficSourceCampaign\GoogleAds\StoreGoogleAdsCampaign;
use App\Actions\CRM\TrafficSourceCampaign\GoogleAds\StoreGoogleAdsKeyword;
use App\Actions\CRM\TrafficSourceCampaign\GoogleAds\UpdateGoogleAdsCampaign;
use App\Actions\CRM\TrafficSourceCampaign\GoogleAds\UpdateGoogleAdsCampaignElement;
use App\Actions\CRM\TrafficSourceCampaign\GoogleAds\UpdateGoogleAdsNegativeKeywords;
use App\Actions\Catalogue\Variant\UpdateVariant;
use App\Actions\Catalogue\Variant\UpdateVariantProductOrder;
use App\Actions\Comms\Email\SendTestEmail;
use App\Actions\Comms\EmailTemplate\UpdateEmailTemplate;
use App\Actions\Comms\Email\StoreEmailVideoThumbnail;
use App\Actions\Comms\Email\UploadImagesToEmail;
use App\Actions\Comms\Mailshot\CancelMailshotSchedule;
use App\Actions\Comms\Mailshot\ConvertMailshotToBlog;
use App\Actions\Comms\Mailshot\DeleteMailshot;
use App\Actions\Comms\Mailshot\DeleteMailshotTemplate;
use App\Actions\Comms\Mailshot\PublishMailShot;
use App\Actions\Comms\Mailshot\ResumeMailshot;
use App\Actions\Comms\Mailshot\SendMailShot;
use App\Actions\Comms\Mailshot\SendMailshotAbTestWinner;
use App\Actions\Comms\Mailshot\SetMailshotAbTest;
use App\Actions\Comms\Mailshot\SetMailshotAsScheduled;
use App\Actions\Comms\Mailshot\SetMailshotSecondWaveStatus;
use App\Actions\Comms\Mailshot\StopMailshot;
use App\Actions\Comms\Mailshot\StoreMailshot;
use App\Actions\Comms\Mailshot\StoreMailshotAsNewTemplate;
use App\Actions\Comms\Mailshot\StoreMailshotTemplate;
use App\Actions\Comms\Mailshot\UpdateMailshot;
use App\Actions\Comms\Mailshot\UpdateMailshotRecipientFilter;
use App\Actions\Comms\Mailshot\UpdateMailshotSecondWave;
use App\Actions\Comms\Mailshot\UpdateMailshotUrlUtm;
use App\Actions\Comms\Mailshot\UpdateMailshotUtmSettings;
use App\Actions\Comms\Mailshot\UpdateMailshotTemplate;
use App\Actions\Comms\Mailshot\UpdateWorkshopMailShot;
use App\Actions\Comms\Outbox\AbandonedCheckout\SendAbandonedCheckoutReminder;
use App\Actions\Comms\Outbox\PublishOutbox;
use App\Actions\Comms\Outbox\StoreWorkshopOutboxTemplate;
use App\Actions\Comms\Outbox\UpdateOutbox;
use App\Actions\Comms\WhatsappOutbox\UpdateWhatsappOutbox;
use App\Actions\Comms\Outbox\UpdateWorkshopOutbox;
use App\Actions\Comms\OutboxHasSubscribers\DeleteOutboxHasSubscriber;
use App\Actions\Comms\OutboxHasSubscribers\StoreManyOutboxHasSubscriber;
use App\Actions\CRM\Customer\StoreCustomerProductFromArtefact;
use App\Actions\CRM\Customer\AddDeliveryAddressToCustomer;
use App\Actions\CRM\Customer\ApproveCustomer;
use App\Actions\CRM\Customer\AnonymiseCustomer;
use App\Actions\CRM\CustomerComms\UnsubscribeCustomerFromMarketing;
use App\Actions\CRM\Customer\DeleteCustomerDeliveryAddress;
use App\Actions\CRM\Customer\RejectCustomer;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\CRM\Customer\UpdateCustomer;
use App\Actions\CRM\Customer\UpdateCustomerCreditLine;
use App\Actions\CRM\Customer\UpdateCustomerAddress;
use App\Actions\CRM\Customer\UpdateCustomerDeliveryAddress;
use App\Actions\CRM\Customer\UpdateCustomersShopType;
use App\Actions\CRM\CustomerComms\UpdateCustomerComms;
use App\Actions\CRM\CustomerNote\StoreCustomerNote;
use App\Actions\Ordering\UpcomingTransaction\DeleteUpcomingTransaction;
use App\Actions\Ordering\UpcomingTransaction\StoreUpcomingTransaction;
use App\Actions\Ordering\UpcomingTransaction\UpdateUpcomingTransaction;
use App\Actions\CRM\Appointment\AcceptAppointment;
use App\Actions\CRM\Appointment\DeclineAppointment;
use App\Actions\CRM\Appointment\RescheduleAppointment;
use App\Actions\CRM\Appointment\StoreAppointment;
use App\Actions\CRM\AppointmentBlock\DeleteAppointmentBlock;
use App\Actions\CRM\AppointmentBlock\StoreAppointmentBlock;
use App\Actions\CRM\Appointment\UpdateAppointment;
use App\Actions\CRM\AppointmentStaff\DeleteAppointmentStaff;
use App\Actions\CRM\AppointmentStaff\StoreAppointmentStaff;
use App\Actions\CRM\AppointmentStaff\UpdateAppointmentStaff;
use App\Actions\CRM\AppointmentType\DeleteAppointmentType;
use App\Actions\CRM\AppointmentType\StoreAppointmentType;
use App\Actions\CRM\AppointmentType\UpdateAppointmentType;
use App\Actions\CRM\Poll\DeletePoll;
use App\Actions\CRM\Poll\StorePoll;
use App\Actions\CRM\Poll\UpdatePoll;
use App\Actions\CRM\Prospect\ImportShopProspects;
use App\Actions\CRM\SocialMedia\ImportSocialMediaInsights;
use App\Actions\CRM\SocialMedia\SyncShopFromMeta;
use App\Actions\CRM\Prospect\Mailshots\SendProspectMailShot;
use App\Actions\CRM\Prospect\Mailshots\StoreProspectMailshot;
use App\Actions\CRM\Prospect\Mailshots\UpdateProspectMailshot;
use App\Actions\CRM\Prospect\Mailshots\UpdateProspectMailshotRecipientFilter;
use App\Actions\CRM\Prospect\StoreProspect;
use App\Actions\CRM\Prospect\UpdateProspect;
use App\Actions\CRM\WebUser\DeleteWebUser;
use App\Actions\CRM\WebUser\StoreWebUser;
use App\Actions\CRM\WebUser\UpdateWebUser;
use App\Actions\Dispatching\Box\DeleteBox;
use App\Actions\Dispatching\Box\StoreBox;
use App\Actions\Dispatching\Box\UpdateBox;
use App\Actions\Dispatching\DeliveryNoteItem\ApplyNewCompositionToDeliveryNoteItem;
use App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItem;
use App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItemPacking;
use App\Actions\Dispatching\DeliveryNoteItem\UpdateDeliveryNoteItemUnpack;
use App\Actions\Dispatching\Printer\PrintShipmentLabel;
use App\Actions\Dispatching\PrintStation\PrintTestLabel;
use App\Actions\Dispatching\PrintStation\RenewPrintStationCode;
use App\Actions\Dispatching\PrintStation\StorePrintStation;
use App\Actions\Dispatching\PrintStation\UpdatePrintStation;
use App\Actions\Dispatching\PrintStation\UpdatePrintStationPrinter;
use App\Actions\Dispatching\Shipment\CorrectShipmentTracking;
use App\Actions\Dispatching\Shipment\DeleteShipment;
use App\Actions\Dispatching\Shipment\DetachShipmentFromPalletReturn;
use App\Actions\Dispatching\Shipment\UI\CreateShipmentInPalletReturnInFulfilment;
use App\Actions\Dispatching\Shipment\UI\CreateShipmentInPalletReturnInWarehouse;
use App\Actions\Dispatching\Trolley\UpdateTrolley;
use App\Actions\Dropshipping\Allegro\Product\MatchPortfolioToCurrentAllegroProduct;
use App\Actions\Dropshipping\Allegro\Product\StoreNewProductToCurrentAllegro;
use App\Actions\Dropshipping\Wix\Product\MatchPortfolioToCurrentWixProduct;
use App\Actions\Dropshipping\Wix\Product\StoreNewProductToCurrentWix;
use App\Actions\Dropshipping\CustomerClient\StoreCustomerClient;
use App\Actions\Dropshipping\CustomerClient\UpdateCustomerClient;
use App\Actions\Dropshipping\CustomerSalesChannel\CheckCustomerSalesChannel;
use App\Actions\Dropshipping\CustomerSalesChannel\CloseCustomerSalesChannel;
use App\Actions\Dropshipping\CustomerSalesChannel\ForceSyncCustomerSalesChannelPortfolios;
use App\Actions\Dropshipping\CustomerSalesChannel\UpdateCustomerSalesChannelSettings;
use App\Actions\Dropshipping\Ebay\Product\MatchBulkNewProductToCurrentEbay;
use App\Actions\Dropshipping\Portfolio\MatchBulkPortfoliosToPlatform;
use App\Actions\Dropshipping\Ebay\Product\MatchPortfolioToCurrentEbayProduct;
use App\Actions\Dropshipping\Ebay\Product\StoreBulkNewProductToCurrentEbay;
use App\Actions\Dropshipping\Ebay\Product\StoreNewProductToCurrentEbay;
use App\Actions\Dropshipping\Portfolio\DeletePortfolio;
use App\Actions\Dropshipping\Portfolio\ImportBulkPortfolios;
use App\Actions\Dropshipping\Portfolio\StoreMultiplePortfolios;
use App\Actions\Dropshipping\Portfolio\UpdatePortfolio;
use App\Actions\Dropshipping\Shopify\Product\CreateNewBulkPortfoliosToShopify;
use App\Actions\Dropshipping\Shopify\Product\MatchBulkPortfoliosToCurrentShopifyProduct;
use App\Actions\Dropshipping\Shopify\Product\MatchPortfolioToCurrentShopifyProduct;
use App\Actions\Dropshipping\Shopify\Product\StoreNewProductToCurrentShopify;
use App\Actions\Dropshipping\Shopify\ResetShopifyChannel;
use App\Actions\Dropshipping\Tiktok\Order\ProcessTiktokOrderShipment;
use App\Actions\Dropshipping\Tiktok\Product\MatchPortfolioToCurrentTiktokProduct;
use App\Actions\Dropshipping\Tiktok\Product\StoreNewProductToCurrentTiktok;
use App\Actions\Dropshipping\WooCommerce\Product\MatchBulkNewProductToCurrentWooCommerce;
use App\Actions\Dropshipping\WooCommerce\Product\MatchPortfolioToCurrentWooProduct;
use App\Actions\Dropshipping\WooCommerce\Product\StoreBulkNewProductToCurrentWooCommerce;
use App\Actions\Dropshipping\WooCommerce\Product\StoreNewProductToCurrentWooCommerce;
use App\Actions\Dropshipping\WooCommerce\ReviveInActiveWooChannel;
use App\Actions\Fulfilment\Fulfilment\StoreFulfilmentFromUI;
use App\Actions\Fulfilment\Fulfilment\UpdateFulfilment;
use App\Actions\Fulfilment\CourierInvoice\UpdateCourierInvoiceLine;
use App\Actions\Fulfilment\CourierInvoice\UploadCourierInvoice;
use App\Actions\Fulfilment\FulfilmentWorkSession\ChargeFulfilmentWorkSession;
use App\Actions\Fulfilment\FulfilmentWorkSession\DeleteFulfilmentWorkSession;
use App\Actions\Fulfilment\FulfilmentWorkSession\StoreFulfilmentWorkSessions;
use App\Actions\Fulfilment\FulfilmentWorkSession\UnchargeFulfilmentWorkSession;
use App\Actions\Fulfilment\FulfilmentWorkSession\UpdateFulfilmentWorkSession;
use App\Actions\Fulfilment\FulfilmentCustomer\StoreFulfilmentCustomer;
use App\Actions\Fulfilment\FulfilmentCustomer\StoreFulfilmentCustomerNote;
use App\Actions\Fulfilment\FulfilmentCustomer\UpdateFulfilmentCustomer;
use App\Actions\Fulfilment\FulfilmentTransaction\DeleteFulfilmentTransaction;
use App\Actions\Fulfilment\FulfilmentTransaction\BulkStoreFulfilmentTransactions;
use App\Actions\Fulfilment\FulfilmentTransaction\StoreFulfilmentTransaction;
use App\Actions\Fulfilment\FulfilmentTransaction\UpdateFulfilmentTransaction;
use App\Actions\Fulfilment\Pallet\AttachPalletsToReturn;
use App\Actions\Fulfilment\Pallet\AttachPalletToReturn;
use App\Actions\Fulfilment\Pallet\BookInPallet;
use App\Actions\Fulfilment\Pallet\DeletePallet;
use App\Actions\Fulfilment\Pallet\DeleteStoredPallet;
use App\Actions\Fulfilment\Pallet\ImportPalletReturnItem;
use App\Actions\Fulfilment\Pallet\PickWholePalletInPalletReturn;
use App\Actions\Fulfilment\Pallet\ReturnPallet;
use App\Actions\Fulfilment\Pallet\SetPalletAsDamaged;
use App\Actions\Fulfilment\Pallet\SetPalletAsLost;
use App\Actions\Fulfilment\Pallet\SetPalletAsNotReceived;
use App\Actions\Fulfilment\Pallet\SetPalletBackToStoring;
use App\Actions\Fulfilment\Pallet\SetPalletRental;
use App\Actions\Fulfilment\Pallet\StoreMultiplePalletsFromDelivery;
use App\Actions\Fulfilment\Pallet\StorePalletCreatedInPalletDelivery;
use App\Actions\Fulfilment\Pallet\UndoBookedInPallet;
use App\Actions\Fulfilment\Pallet\UndoNotReceivedPallet;
use App\Actions\Fulfilment\Pallet\UpdatePallet;
use App\Actions\Fulfilment\Pallet\UpdatePalletLocation;
use App\Actions\Fulfilment\PalletDelivery\CancelPalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\ConfirmPalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\DeleteBookedInPalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\DeletePalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\ImportPalletsInPalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\ImportPalletsInPalletDeliveryWithStoredItems;
use App\Actions\Fulfilment\PalletDelivery\Pdf\PdfPalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\ReceivePalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\SetPalletDeliveryAsBookedIn;
use App\Actions\Fulfilment\PalletDelivery\StartBookingPalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\SubmitAndConfirmPalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\UpdatePalletDelivery;
use App\Actions\Fulfilment\PalletReturn\AddAddressToPalletReturn;
use App\Actions\Fulfilment\PalletReturn\CancelPalletReturn;
use App\Actions\Fulfilment\PalletReturn\DeleteDispatchedPalletReturn;
use App\Actions\Fulfilment\PalletReturn\DeletePalletReturn;
use App\Actions\Fulfilment\PalletReturn\DeletePalletReturnAddress;
use App\Actions\Fulfilment\PalletReturn\DetachPalletFromReturn;
use App\Actions\Fulfilment\PalletReturn\DispatchPalletReturn;
use App\Actions\Fulfilment\PalletReturnLeaflet\PrintPalletReturnLeaflet;
use App\Actions\Fulfilment\PalletReturnLeaflet\PrintPalletReturnLeafletInBrowser;
use App\Actions\Fulfilment\PalletReturn\PrintPalletReturnDocuments;
use App\Actions\Fulfilment\PalletReturn\Pdf\PdfPalletReturn;
use App\Actions\Fulfilment\PalletReturn\Pdf\PdfPalletReturnParcelDocuments;
use App\Actions\Fulfilment\PalletReturn\Pdf\PdfPalletReturnShippingLabel;
use App\Actions\Fulfilment\PalletReturn\Pdf\PdfPickingPalletReturn;
use App\Actions\Fulfilment\PalletReturn\Pdf\PdfPickingStoredItemReturn;
use App\Actions\Fulfilment\PalletReturn\PickedPalletReturnWithStoredItems;
use App\Actions\Fulfilment\PalletReturn\RevertPalletReturnToInProcess;
use App\Actions\Fulfilment\PalletReturn\RevertPalletReturnToPicking;
use App\Actions\Fulfilment\PalletReturn\SwitchPalletReturnDeliveryAddress;
use App\Actions\Fulfilment\PalletReturn\UpdatePalletReturn;
use App\Actions\Fulfilment\PalletReturn\UpdatePalletReturnDeliveryAddress;
use App\Actions\Fulfilment\PalletReturnItem\NotPickedPalletFromReturn;
use App\Actions\Fulfilment\PalletReturnItem\PickNewPalletReturnItem;
use App\Actions\Fulfilment\PalletReturnItem\PickPalletReturnItemInPalletReturnWithStoredItem;
use App\Actions\Fulfilment\PalletReturnItem\SetNotPickedPallet;
use App\Actions\Fulfilment\PalletReturnItem\SyncPalletReturnItem;
use App\Actions\Fulfilment\PalletReturnItem\UndoPalletReturnItem;
use App\Actions\Fulfilment\PalletReturnItem\UndoPickingPalletFromReturn;
use App\Actions\Fulfilment\PalletReturnItem\UndoStoredItemPick;
use App\Actions\Fulfilment\RecurringBill\ConsolidateRecurringBill;
use App\Actions\Fulfilment\RecurringBill\UpdateRecurringBilling;
use App\Actions\Fulfilment\RecurringBillTransaction\DeleteRecurringBillTransaction;
use App\Actions\Fulfilment\RecurringBillTransaction\StoreRecurringBillTransaction;
use App\Actions\Fulfilment\RecurringBillTransaction\UpdateRecurringBillTransaction;
use App\Actions\Fulfilment\RentalAgreement\PublishRentalAgreementPrices;
use App\Actions\Fulfilment\RentalAgreement\UpdateRentalAgreement;
use App\Actions\Fulfilment\Space\StopSpaceRental;
use App\Actions\Fulfilment\Space\StoreSpace;
use App\Actions\Fulfilment\Space\UpdateSpace;
use App\Actions\Fulfilment\StoredItem\AttachStoredItemToReturn;
use App\Actions\Fulfilment\StoredItem\DeleteStoredItem;
use App\Actions\Fulfilment\StoredItem\MarkStoredItemAsDiscontinuing;
use App\Actions\Fulfilment\StoredItem\MoveStoredItem;
use App\Actions\Fulfilment\StoredItem\ResetAuditStoredItemToPallet;
use App\Actions\Fulfilment\StoredItem\SyncStoredItemPallet;
use App\Actions\Fulfilment\StoredItem\SyncStoredItemToPallet;
use App\Actions\Fulfilment\StoredItem\SyncStoredItemToPalletAudit;
use App\Actions\Fulfilment\StoredItem\UpdateStoredItem;
use App\Actions\Goods\Barcode\AssignNextBarcodeToTradeUnit;
use App\Actions\Goods\Barcode\StoreBarcode;
use App\Actions\Goods\Barcode\UpdateBarcode;
use App\Actions\Goods\Stock\StoreStock;
use App\Actions\Goods\Stock\UpdateStock;
use App\Actions\Goods\StockHasSupplierProduct\SetStockPreferredSupplierProduct;
use App\Actions\Goods\StockFamily\StoreStockFamily;
use App\Actions\Goods\StockFamily\UpdateStockFamily;
use App\Actions\Goods\TradeUnit\AttachTradeUnitsToTradeUnitFamily;
use App\Actions\Goods\TradeUnit\DeleteTradeUnitTariffCodeOverride;
use App\Actions\Goods\TradeUnit\SetTradeUnitTariffCodeOverride;
use App\Actions\Helpers\TariffCode\UpdateTariffCode;
use App\Actions\Goods\TradeUnit\UpdateTradeUnitTranslations;
use App\Actions\Goods\TradeUnitFamily\StoreTradeUnitFamily;
use App\Actions\Goods\TradeUnitFamily\UI\AssignBrandTagsToTradeUnitFamily;
use App\Actions\Goods\TradeUnitFamily\UpdateTradeUnitFamily;
use App\Actions\Goods\Ingredient\MergeIngredient;
use App\Actions\Goods\Ingredient\UpdateIngredient;
use App\Actions\GoodsIn\StockDelivery\StoreStockDeliveryFromPurchaseOrder;
use App\Actions\GoodsIn\StockDelivery\AddPurchaseOrdersToStockDelivery;
use App\Actions\GoodsIn\StockDelivery\AddPurchaseOrderItemsToNewAgentContainer;
use App\Actions\GoodsIn\StockDelivery\AddPurchaseOrderItemsToStockDelivery;
use App\Actions\GoodsIn\StockDelivery\AddItemNotOnPurchaseOrderToStockDelivery;
use App\Actions\GoodsIn\StockDelivery\PreviewStockDeliveryItemsImport;
use App\Actions\GoodsIn\StockDelivery\RemovePurchaseOrderFromStockDelivery;
use App\Actions\GoodsIn\StockDelivery\RemovePurchaseOrderItemFromStockDelivery;
use App\Actions\GoodsIn\StockDelivery\DeleteStockDelivery;
use App\Actions\GoodsIn\StockDelivery\CancelStockDelivery;
use App\Actions\GoodsIn\StockDelivery\DispatchStockDelivery;
use App\Actions\GoodsIn\StockDelivery\ReceiveStockDelivery;
use App\Actions\GoodsIn\StockDelivery\RecordStockDeliveryGoodsInCheck;
use App\Actions\GoodsIn\StockDelivery\UndispatchStockDelivery;
use App\Actions\GoodsIn\StockDelivery\UnreceiveStockDelivery;
use App\Actions\GoodsIn\StockDelivery\UpdateStockDelivery;
use App\Actions\GoodsIn\StockDelivery\CloseStockDeliveryBookingIn;
use App\Actions\GoodsIn\PartnerTruck\ClosePartnerTruck;
use App\Actions\GoodsIn\PartnerTruck\ReceivePartnerTruck;
use App\Actions\GoodsIn\StockDelivery\StartStockDeliveryCosting;
use App\Actions\GoodsIn\StockDelivery\ReopenStockDeliveryCosting;
use App\Actions\GoodsIn\StockDelivery\FinishStockDeliveryCosting;
use App\Actions\GoodsIn\StockDelivery\AttachStockDeliveryCostInvoice;
use App\Actions\GoodsIn\StockDelivery\RemoveStockDeliveryAttachment;
use App\Actions\GoodsIn\StockDelivery\StoreStockDeliveryCost;
use App\Actions\GoodsIn\StockDeliveryServiceInvoice\DeleteStockDeliveryServiceInvoice;
use App\Actions\GoodsIn\StockDeliveryServiceInvoice\MarkStockDeliveryServiceInvoicePaid;
use App\Actions\GoodsIn\StockDeliveryServiceInvoice\StoreStockDeliveryServiceInvoice;
use App\Actions\GoodsIn\StockDeliveryServiceInvoice\UpdateStockDeliveryServiceInvoice;
use App\Actions\GoodsIn\StockDelivery\UpdateStockDeliveryCost;
use App\Actions\GoodsIn\StockDelivery\DeleteStockDeliveryCost;
use App\Actions\GoodsIn\StockDelivery\DistributeStockDeliveryExtraCost;
use App\Actions\GoodsIn\StockDeliveryItem\SetStockDeliveryItemAsChecked;
use App\Actions\GoodsIn\StockDeliveryItem\SetStockDeliveryItemAsPlaced;
use App\Actions\GoodsIn\StockDeliveryItem\SetStockDeliveryItemCheckedQuantity;
use App\Actions\GoodsIn\StockDeliveryItem\SetStockDeliveryItemRemainderNotReceived;
use App\Actions\GoodsIn\StockDeliveryItem\UpdateStockDeliveryItemCost;
use App\Actions\GoodsIn\StockDeliveryItem\ResolveStockDeliveryItemDiscrepancy;
use App\Actions\GoodsIn\StockDeliveryItem\ChangeStockDeliveryItemQuantity;
use App\Actions\GoodsIn\StockDeliveryItem\SetStockDeliveryItemCbmInContainer;
use App\Actions\GoodsIn\StockDeliveryItem\SetStockDeliveryItemPackedInside;
use App\Actions\GoodsIn\StockDeliveryItem\SetStockDeliveryItemCustomsLine;
use App\Actions\GoodsIn\StockDelivery\UpdateStockDeliveryCustoms;
use App\Actions\GoodsIn\StockDelivery\UpdateStockDeliveryImportFile;
use App\Actions\GoodsIn\StockDelivery\UI\DownloadStockDeliveryImportFileDocuments;
use App\Actions\GoodsIn\StockDeliveryClaim\UpdateStockDeliveryClaim;
use App\Actions\GoodsIn\StockDeliveryFollowUp\CreateSupplierInstructionFromFeedback;
use App\Actions\GoodsIn\StockDeliveryFollowUp\CreateSupplierInstructionFromItemFeedback;
use App\Actions\GoodsIn\StockDeliveryFollowUp\DeleteStockDeliveryItemFeedback;
use App\Actions\GoodsIn\StockDeliveryFollowUp\StoreStockDeliveryFeedback;
use App\Actions\GoodsIn\StockDeliveryFollowUp\StoreStockDeliveryItemFeedback;
use App\Actions\GoodsIn\StockDeliveryFollowUp\UpdateStockDeliveryFeedback;
use App\Actions\GoodsIn\StockDeliveryFollowUp\UpdateStockDeliveryItemFeedback;
use App\Actions\GoodsIn\StockDeliveryItem\UpdateStateToConfirmedStockDeliveryItem;
use App\Actions\GoodsIn\StockDeliveryItem\SetStockDeliveryItemBatches;
use App\Actions\GoodsIn\StockDeliveryItem\UpsertStockDeliveryItemPlaced;
use App\Actions\GoodsIn\StockDeliveryItem\UpdateStateToReadyToShipStockDeliveryItem;
use App\Actions\GoodsIn\StockDeliveryItem\StepBackStockDeliveryItemShippingState;
use App\Actions\Helpers\AwsEmail\SendIdentityEmailVerification;
use App\Actions\Helpers\Brand\AttachBrandToModel;
use App\Actions\Helpers\Brand\AttachBrandToMultipleModel;
use App\Actions\Helpers\Brand\DeleteBrand;
use App\Actions\Helpers\Brand\DetachBrandFromModel;
use App\Actions\Helpers\Brand\StoreBrand;
use App\Actions\Helpers\Brand\UpdateBrand;
use App\Actions\Helpers\Dashboard\BreakDashboardTimeSeriesCache;
use App\Actions\Helpers\GoogleDrive\AuthorizeClientGoogleDrive;
use App\Actions\Helpers\Media\AttachAttachmentToModel;
use App\Actions\GoodsIn\StockDelivery\ReadStockDeliveryInvoice;
use App\Actions\GoodsIn\StockDelivery\RemoveStockDeliveryItemsFromStockDelivery;
use App\Actions\GoodsIn\StockDelivery\SetStockDeliveryItemsShippingState;
use App\Actions\GoodsIn\StockDelivery\SetStockDeliveryShippingState;
use App\Actions\GoodsIn\StockDelivery\RemoveStockDeliveryUnbackedCosts;
use App\Actions\GoodsIn\StockDelivery\ReadStockDeliveryServiceInvoice;
use App\Actions\GoodsIn\StockDelivery\ApplyStockDeliveryInvoiceCosting;
use App\Actions\GoodsIn\StockDelivery\ApplyStockDeliveryServiceInvoiceReading;
use App\Actions\Helpers\Media\AttachImagesToModel;
use App\Actions\Helpers\Media\DetachAttachmentFromModel;
use App\Actions\Helpers\Media\UpdateModelAttachment;
use App\Actions\Helpers\Snapshot\ApplyWebsiteMenuSnapshot;
use App\Actions\Helpers\Snapshot\SetSnapshotAsLive;
use App\Actions\Helpers\Snapshot\UpdateSnapshot;
use App\Actions\Helpers\Tag\AttachTagsToModel;
use App\Actions\Helpers\Tag\DeleteTag;
use App\Actions\Helpers\Tag\DetachTagFromModel;
use App\Actions\Helpers\Tag\StoreTag;
use App\Actions\Helpers\Tag\UpdateTag;
use App\Actions\Helpers\Translations\RecordTranslationReview;
use App\Actions\Catalogue\TextVersion\CheckCatalogueTextVersions;
use App\Actions\Catalogue\TextVersion\GetCatalogueTextVersions;
use App\Actions\Catalogue\TextVersion\RestoreCatalogueTextVersion;
use App\Actions\Helpers\Translations\Translate;
use App\Actions\Helpers\Translations\TranslateFromMaster;
use App\Actions\HumanResources\CalendarEvent\DeleteCalendarEvent;
use App\Actions\HumanResources\CalendarEvent\StoreCalendarEvent;
use App\Actions\HumanResources\CalendarEvent\UpdateCalendarEvent;
use App\Actions\HumanResources\Clocking\DeleteClocking;
use App\Actions\HumanResources\Clocking\StoreManualClocking;
use App\Actions\Inventory\OrgStock\SuggestOrgStockDiscontinue;
use App\Actions\Inventory\WarehouseTeam\DeleteWarehouseTeamClocking;
use App\Actions\Inventory\WarehouseTeam\StoreWarehouseTeamClocking;
use App\Actions\Inventory\WarehouseTeam\UpdateWarehouseTeamClocking;
use App\Actions\HumanResources\Clocking\UpdateClockingNotes;
use App\Actions\HumanResources\Timesheet\DeleteTimesheet;
use App\Actions\HumanResources\ClockingMachine\DeleteClockingMachine;
use App\Actions\HumanResources\ClockingMachine\GenerateClockingMachineQrCode;
use App\Actions\HumanResources\ClockingMachine\SetClockingMachineKioskToken;
use App\Actions\HumanResources\ClockingMachine\StoreClockingMachine;
use App\Actions\HumanResources\ClockingMachine\RegenerateClockingMachineQRCodeHash;
use App\Actions\HumanResources\ClockingMachine\ToggleClockingMachineQRCodeActive;
use App\Actions\HumanResources\ClockingMachine\UpdateClockingMachine;
use App\Actions\HumanResources\ClockingMachine\UpdateClockingMachineQRCode;
use App\Actions\HumanResources\ClockingMachine\ValidateClockingMachineQrCode;
use App\Actions\HumanResources\ClockingMachineCoordinatePolicy\DeleteClockingMachineCoordinatePolicy;
use App\Actions\HumanResources\ClockingMachineCoordinatePolicy\StoreClockingMachineCoordinatePolicy;
use App\Actions\HumanResources\ClockingMachineCoordinatePolicy\UpdateClockingMachineCoordinatePolicy;
use App\Actions\HumanResources\ClockingMachineCoordinatePolicyRule\DeleteClockingMachineCoordinatePolicyRule;
use App\Actions\HumanResources\ClockingMachineCoordinatePolicyRule\StoreClockingMachineCoordinatePolicyRule;
use App\Actions\HumanResources\ClockingMachineCoordinatePolicyRule\UpdateClockingMachineCoordinatePolicyRule;
use App\Actions\HumanResources\Employee\DeleteEmployee;
use App\Actions\HumanResources\Employee\StoreEmployee;
use App\Actions\HumanResources\Employee\UpdateEmployee;
use App\Actions\HumanResources\EmployeeContract\DeleteEmployeeContract;
use App\Actions\HumanResources\EmployeeContract\PreviewContractLeaveBalances;
use App\Actions\HumanResources\EmployeeContract\StoreEmployeeContract;
use App\Actions\HumanResources\EmployeeContract\UpdateEmployeeContract;
use App\Actions\HumanResources\EmployeeContract\UpdateLeaveBalanceAdjustment;
use App\Actions\HumanResources\JobPosition\DeleteJobPosition;
use App\Actions\HumanResources\JobPosition\StoreJobPosition;
use App\Actions\HumanResources\JobPosition\UpdateJobPosition;
use App\Actions\HumanResources\Leave\GenerateEmployeeLeaveBalance;
use App\Actions\HumanResources\TimeTracker\ClockInTimeTracker;
use App\Actions\HumanResources\TimeTracker\ClockOutTimeTracker;
use App\Actions\HumanResources\TimeTracker\DeleteTimeTracker;
use App\Actions\HumanResources\Workplace\DeleteWorkplace;
use App\Actions\HumanResources\Workplace\StoreWorkplace;
use App\Actions\HumanResources\Workplace\UpdateWorkplace;
use App\Actions\Masters\CloneFamilyAndProductsFromMaster;
use App\Actions\Masters\MasterAsset\CloneMasterAssetToOtherShop;
use App\Actions\Masters\MasterAsset\CopyMasterAssetToMasterShop;
use App\Actions\Masters\MasterAsset\DeleteImageFromMasterProduct;
use App\Actions\Masters\MasterAsset\Json\GetTradeUnitDataForMasterProductCreation;
use App\Actions\Masters\MasterAsset\FixMasterAssetAnomaliesFromMaster;
use App\Actions\Masters\MasterAsset\KillAllMasterAssetRebelProducts;
use App\Actions\Masters\MasterAsset\KillMasterAssetRebelProduct;
use App\Actions\Masters\MasterAsset\RepairMasterAssetTradeUnitsToChildren;
use App\Actions\Masters\MasterAsset\StoreMasterProductFromTradeUnits;
use App\Actions\Masters\MasterAsset\UpdateBulkMasterProduct;
use App\Actions\Masters\MasterAsset\UpdateMasterAsset;
use App\Actions\Masters\MasterAsset\UpdateBulkMasterAssetsPrices;
use App\Actions\Masters\MasterAsset\UpdateMasterAssetsPricesFromList;
use App\Actions\Masters\MasterAsset\UpdateMasterAssetPrices;
use App\Actions\Masters\MasterAsset\UpdateMasterAssetMainPrices;
use App\Actions\Masters\MasterAsset\UpdateMasterAssetPartnerPrices;
use App\Actions\Masters\Competitor\RefreshCompetitorIntel;
use App\Actions\Masters\Competitor\SearchCompetitorsForMasterAsset;
use App\Actions\Masters\Competitor\ReviewMasterAssetCompetitorProduct;
use App\Actions\Masters\Competitor\StoreCompetitor;
use App\Actions\Masters\Competitor\StoreCompetitorPriceCheck;
use App\Actions\Masters\Competitor\UpdateCompetitor;
use App\Actions\Masters\MasterAsset\DismissMasterAssetPriceTip;
use App\Actions\Masters\MasterAsset\UpdateMasterAssetImageAlt;
use App\Actions\Masters\MasterAsset\UpdateMasterAssetIndex;
use App\Actions\Masters\MasterAsset\UpdateMasterProductImages;
use App\Actions\Masters\MasterAsset\UpdateMultipleMasterProductsFamily;
use App\Actions\Masters\MasterAsset\UploadAudioToMasterProduct;
use App\Actions\Masters\MasterAsset\UploadImagesToMasterProduct;
use App\Actions\Masters\MasterCollection\AttachMasterCollectionToModel;
use App\Actions\Masters\MasterCollection\AttachModelsToMasterCollection;
use App\Actions\Masters\MasterCollection\ReorderMasterProductsInMasterCollection;
use App\Actions\Masters\MasterCollection\ReorderMasterFamiliesInMasterCollection;
use App\Actions\Masters\MasterCollection\AttachMultipleParentsToAMasterCollection;
use App\Actions\Masters\MasterCollection\DeleteImageFromMasterCollection;
use App\Actions\Masters\MasterCollection\DeleteMasterCollection;
use App\Actions\Masters\MasterCollection\DetachMasterCollectionFromModel;
use App\Actions\Masters\MasterCollection\DetachMasterModelFromMasterCollection;
use App\Actions\Masters\MasterCollection\StoreMasterCollection;
use App\Actions\Masters\MasterCollection\UpdateMasterCollection;
use App\Actions\Masters\MasterCollection\UpdateMasterCollectionImages;
use App\Actions\Masters\MasterCollection\UploadImagesToMasterCollection;
use App\Actions\Masters\MasterProductCategory\AttachMasterFamiliesToMasterSubDepartment;
use App\Actions\Masters\MasterProductCategory\DeleteImageFromMasterProductCategory;
use App\Actions\Masters\MasterProductCategory\DetachFamilyToMasterSubDepartment;
use App\Actions\Masters\MasterProductCategory\RelatedChild\RelatedMasterProductCategories\SyncMasterProductCategoryRelatedMasterProductCategories;
use App\Actions\Catalogue\ProductCategory\ReorderFamiliesInDepartment;
use App\Actions\Masters\MasterProductCategory\ReorderMasterFamiliesInMasterDepartment;
use App\Actions\Masters\MasterProductCategory\RelatedChild\RelatedMasterProducts\SyncMasterProductCategoryRelatedMasterAssets;
use App\Actions\Masters\MasterProductCategory\StoreMasterDepartment;
use App\Actions\Masters\MasterProductCategory\StoreMasterFamily;
use App\Actions\Masters\MasterProductCategory\StoreMasterSubDepartment;
use App\Actions\Masters\MasterProductCategory\UpdateMasterProductCategory;
use App\Actions\Masters\MasterProductCategory\UpdateMasterProductCategoryImages;
use App\Actions\Masters\MasterProductCategory\UpdateMasterProductCategoryTranslations;
use App\Actions\Masters\MasterProductCategory\UpdateMasterSubDepartmentsMasterDepartment;
use App\Actions\Masters\MasterProductCategory\UploadImagesToMasterProductCategory;
use App\Actions\Masters\MasterShop\StoreMasterShop;
use App\Actions\Masters\MasterShop\UpdateMasterShop;
use App\Actions\Masters\MasterShop\UpdateMasterShopPriceExchange;
use App\Actions\Masters\MasterVariant\StoreMasterVariant;
use App\Actions\Masters\MasterVariant\UpdateMasterVariant;
use App\Actions\Masters\MasterVariant\UpdateMasterVariantProductOrder;
use App\Actions\Ordering\Order\StoreOrder;
use App\Actions\Ordering\Order\StoreSubmittedOrder;
use App\Actions\Ordering\Purge\StorePurge;
use App\Actions\Ordering\Purge\UpdatePurge;
use App\Actions\Procurement\OrgPartner\PreparePartnerShoppingListOrder;
use App\Actions\Procurement\OrgPartner\StoreRescuePurchaseOrder;
use App\Actions\Procurement\OrgAgent\UpdateOrgAgent;
use App\Actions\Procurement\OrgSupplier\StoreOrgSupplier;
use App\Actions\Procurement\OrgSupplier\UpdateOrgSupplier;
use App\Actions\Procurement\OrgSupplierProducts\UpdateOrgSupplierProduct;
use App\Actions\Procurement\OrgSupplierProducts\UpdateOrgSupplierProductMinimumCartonOrder;
use App\Actions\Procurement\PurchaseOrder\PokeOrganisationsForMinimumOrder;
use App\Actions\Procurement\OrgSupplierProducts\LinkOrgSupplierProductToGroupSko;
use App\Actions\Procurement\OrgSupplierProducts\UpdateOrgSupplierProductAgentDetails;
use App\Actions\Procurement\OrgSupplierProducts\SetAgentSupplierProductPreferred;
use App\Actions\Procurement\OrgSupplierProducts\UpdateOrgSupplierProductCartonBarcode;
use App\Actions\Procurement\OrgSupplierProducts\UpdateOrgSupplierProductCartonWeights;
use App\Actions\Procurement\OrgSupplierProducts\UpdateOrgSupplierProductSupplierContacts;
use App\Actions\Procurement\OrgSupplierProducts\UpdateAgentSupplierContacts;
use App\Actions\Procurement\OrgSupplierProducts\UpdateAgentSupplierStockFamily;
use App\Actions\Procurement\PurchaseOrder\ConfirmPurchaseOrderPayment;
use App\Actions\Procurement\PurchaseOrder\RemindPurchaseOrderBalancePayment;
use App\Actions\Procurement\PurchaseOrder\RemovePurchaseOrderAttachment;
use App\Actions\Procurement\PurchaseOrder\DeletePurchaseOrder;
use App\Actions\Procurement\PurchaseOrder\DeleteEmptyPurchaseOrders;
use App\Actions\Procurement\PurchaseOrder\DeletePurchaseOrderTransaction;
use App\Actions\Procurement\PurchaseOrder\ImportPurchaseOrderTransactions;
use App\Actions\Procurement\PurchaseOrder\UndoPurchaseOrderPayment;
use App\Actions\Procurement\PurchaseOrder\RevertPurchaseOrderToSubmitted;
use App\Actions\Procurement\PurchaseOrder\StorePurchaseOrder;
use App\Actions\Procurement\ProcurementNote\StoreProcurementNote;
use App\Actions\Procurement\ProcurementNote\UpdateProcurementNote;
use App\Actions\Procurement\SupplierAgreedTerm\AcceptAgreedTermDifferences;
use App\Actions\Procurement\SupplierAgreedTerm\StoreSupplierAgreedTerm;
use App\Actions\Procurement\SupplierAgreedTerm\WithdrawSupplierAgreedTerm;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrder;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderJourneyStage;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderReference;
use App\Actions\Procurement\PurchaseOrder\ChangePurchaseOrderSupplier;
use App\Actions\Procurement\PurchaseOrder\UI\GetPurchaseOrderChangeSupplierOptions;
use App\Actions\Procurement\PurchaseOrder\CloseOldPurchaseOrder;
use App\Actions\Procurement\PurchaseOrder\MarkPurchaseOrderStage;
use App\Actions\Procurement\PurchaseOrder\SkipPurchaseOrderStage;
use App\Actions\Procurement\PurchaseOrder\RejectPurchaseOrderSupplierDepositRequest;
use App\Actions\Procurement\PurchaseOrder\UndoCloseOldPurchaseOrder;
use App\Actions\Procurement\PurchaseOrderChase\StorePurchaseOrderChase;
use App\Actions\SupplyChain\SupplierChangeRequest\DecideSupplierChangeRequest;
use App\Actions\SupplyChain\SupplierChangeRequest\StoreSupplierChangeRequest;
use App\Actions\Procurement\PurchaseOrder\AttachPurchaseOrderComplianceDocument;
use App\Actions\Procurement\PurchaseOrder\CheckPurchaseOrderComplianceDocument;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderStateToCancelled;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderStateFromCancelled;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderStateToConfirmed;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderStateToInProcess;
use App\Actions\Procurement\PurchaseOrder\SetPurchaseOrderReadyToSend;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderStateToSubmitted;
use App\Actions\Procurement\PurchaseOrderTransaction\AnswerPurchaseOrderPriceRequests;
use App\Actions\Procurement\PurchaseOrderTransaction\AnswerPurchaseOrderTransactionPriceChange;
use App\Actions\Procurement\PurchaseOrderTransaction\GetPurchaseOrderPriceRequests;
use App\Actions\Procurement\PurchaseOrderTransaction\AnswerPurchaseOrderTransactionQuantityChange;
use App\Actions\Procurement\PurchaseOrderTransaction\AskPurchaseOrderTransactionPriceChange;
use App\Actions\Procurement\PurchaseOrderTransaction\AskPurchaseOrderTransactionQuantityChange;
use App\Actions\Procurement\PurchaseOrderTransaction\CancelPurchaseOrderTransactionPriceChange;
use App\Actions\Procurement\PurchaseOrderTransaction\CancelPurchaseOrderTransactionQuantityChange;
use App\Actions\Procurement\PurchaseOrderTransaction\CancelPurchaseOrderTransaction;
use App\Actions\Procurement\PurchaseOrderTransaction\GetPurchaseOrderTransactionMoveSuppliers;
use App\Actions\Procurement\PurchaseOrderTransaction\MovePurchaseOrderTransactionToSupplier;
use App\Actions\Procurement\PurchaseOrderTransaction\MovePurchaseOrderTransactionsToSupplier;
use App\Actions\Procurement\PurchaseOrderTransaction\UndoCancelPurchaseOrderTransaction;
use App\Actions\Procurement\PurchaseOrderTransaction\UndoMovePurchaseOrderTransaction;
use App\Actions\Procurement\PurchaseOrderTransaction\GetPurchaseOrderPullSources;
use App\Actions\Procurement\PurchaseOrderTransaction\GetPurchaseOrderPullSourceLines;
use App\Actions\Procurement\PurchaseOrderTransaction\PullPurchaseOrderTransactions;
use App\Actions\Procurement\PurchaseOrderTransaction\GetBabyPurchaseOrderSplit;
use App\Actions\Procurement\PurchaseOrderTransaction\SplitPurchaseOrderTransactionsToBabyPurchaseOrder;
use App\Actions\Procurement\PurchaseOrderTransaction\PackPurchaseOrderTransaction;
use App\Actions\Procurement\PurchaseOrderTransaction\KeepPurchaseOrderTransactionAtAgent;
use App\Actions\Procurement\PurchaseOrderTransaction\StorePurchaseOrderTransactionReplacement;
use App\Actions\Procurement\PurchaseOrderTransaction\StorePurchaseOrderTransactionReplacements;
use App\Actions\Procurement\PurchaseOrderTransaction\UndoKeepPurchaseOrderTransactionAtAgent;
use App\Actions\Procurement\PurchaseOrderTransaction\PackPurchaseOrderTransactions;
use App\Actions\Procurement\PurchaseOrderTransaction\UnpackPurchaseOrderTransaction;
use App\Actions\Procurement\PurchaseOrderTransaction\SetPurchaseOrderTransactionAgentUnitExpense;
use App\Actions\Procurement\PurchaseOrderTransaction\StorePurchaseOrderTransaction;
use App\Actions\Procurement\PurchaseOrderTransaction\UpdatePurchaseOrderTransaction;
use App\Actions\Production\Artefact\AttachManufactureTaskToArtefact;
use App\Actions\Production\Artefact\SetManufactureStepTiers;
use App\Actions\Production\Artisan\AttachArtisan;
use App\Actions\Production\Artisan\DetachArtisan;
use App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep;
use App\Actions\Production\Artefact\DeleteArtefactComplianceItem;
use App\Actions\Production\Artefact\DetachManufactureTaskFromArtefact;
use App\Actions\Production\Artefact\DetachRawMaterialFromRecipeStep;
use App\Actions\Production\Artefact\ImportArtefact;
use App\Actions\Production\Artefact\Label\DeleteArtefactLabel;
use App\Actions\Production\Artefact\Label\DownloadArtefactLabelPdf;
use App\Actions\Production\Artefact\Label\PdfArtefactLabelSheet;
use App\Actions\Production\Artefact\Label\PublishArtefactLabel;
use App\Actions\Production\Artefact\Label\StoreArtefactLabel;
use App\Actions\Production\Artefact\Label\UnpublishArtefactLabel;
use App\Actions\Production\Artefact\Label\UpdateArtefactLabel;
use App\Actions\Production\Artefact\Label\UpdateArtefactLabelOnArtwork;
use App\Actions\Goods\Stock\UpdateStockLabelMandatoryInformation;
use App\Actions\Production\Artefact\MoveArtefactsToDepartment;
use App\Actions\Production\Artefact\MoveArtefactsToFamily;
use App\Actions\Production\Artefact\SetArtefactsState;
use App\Actions\Production\Artefact\LaunchArtefact;
use App\Actions\Production\Artefact\BranchArtefact;
use App\Actions\Production\Artefact\MergeArtefactBranch;
use App\Actions\Production\Artefact\CancelArtefactDevelopment;
use App\Actions\Production\Artefact\ConfirmArtefactRecipeQuantities;
use App\Actions\Production\Artefact\DecideArtefactDevelopmentReview;
use App\Actions\Production\Artefact\StoreArtefactDevelopmentFeedback;
use App\Actions\Production\Production\SetDevelopmentReviewSettings;
use App\Actions\Production\ManufactureDayPlan\ApproveManufactureDayPlan;
use App\Actions\Production\ManufactureDayPlan\DeleteArtisanExclusion;
use App\Actions\Production\ManufactureDayPlan\ProposeManufactureDayPlan;
use App\Actions\Production\ManufactureDayPlan\SetDayPlanSettings;
use App\Actions\Production\ManufactureDayPlan\ShareManufactureDayPlanStep;
use App\Actions\Production\ManufactureDayPlan\StoreArtisanExclusion;
use App\Actions\Production\ManufactureDayPlan\UpdateManufactureDayPlan;
use App\Actions\Production\ManufactureDayPlan\UpdateManufactureDayPlanStep;
use App\Actions\Production\Production\SetProductionPrePickShortfalls;
use App\Actions\Production\Production\SetProductionRawMaterialBatches;
use App\Actions\Production\JobOrder\StoreTrialRunJobOrder;
use App\Actions\Production\Artefact\SetArtefactsBatchSize;
use App\Actions\Production\Artefact\SetArtefactsShelfLife;
use App\Actions\Production\Artefact\SetArtefactsMixBatch;
use App\Actions\Production\Artefact\RerateArtefactSessionsAsDevelopment;
use App\Actions\Production\Artefact\SetArtefactsStepDevelopment;
use App\Actions\Production\Artefact\SetArtefactsRecipe;
use App\Actions\Production\ArtefactFamily\DeleteArtefactFamily;
use App\Actions\Production\ArtefactFamily\MoveArtefactFamiliesToDepartment;
use App\Actions\Production\ArtefactFamily\StoreArtefactFamily;
use App\Actions\Production\ArtefactFamily\UpdateArtefactFamily;
use App\Actions\Production\Artefact\StoreArtefact;
use App\Actions\Production\Artefact\StoreArtefactComplianceItem;
use App\Actions\Production\Artefact\UpdateArtefact;
use App\Actions\Production\Artefact\UpdateArtefactComplianceItem;
use App\Actions\Production\ArtefactDepartment\StoreArtefactDepartment;
use App\Actions\Production\ArtefactDepartment\UpdateArtefactDepartment;
use App\Actions\Production\JobOrder\CancelJobOrder;
use App\Actions\Production\JobOrder\ConfirmJobOrder;
use App\Actions\Production\JobOrder\HoldJobOrder;
use App\Actions\Production\JobOrder\ReceiveJobOrderIntoStock;
use App\Actions\Production\JobOrder\StoreJobOrder;
use App\Actions\Production\JobOrderItem\DeleteJobOrderItem;
use App\Actions\Production\JobOrderItem\StoreJobOrderItem;
use App\Actions\Production\JobOrderItem\SplitJobOrderItem;
use App\Actions\Production\JobOrderItem\UpdateJobOrderItem;
use App\Actions\Production\ManufactureArtisanDay\ResolveManufactureArtisanDay;
use App\Actions\Production\ManufacturePayrollAdjustment\ApproveManufacturePayrollAdjustment;
use App\Actions\Production\ManufactureTaskSession\ReviewUnderTargetManufactureTaskSession;
use App\Actions\Production\ManufactureTaskSession\AcknowledgeManufactureTaskSessionShiftEnd;
use App\Actions\Production\ManufactureTaskSession\CorrectManufactureTaskSessionQuantity;
use App\Actions\Production\ManufactureTaskSession\EditManufactureTaskSessionTimes;
use App\Actions\Production\ManufactureTaskSession\OverrideManufactureTaskSessionBand;
use App\Actions\Production\ManufactureTaskSession\VoidManufactureTaskSession;
use App\Actions\Production\ManufactureTaskSession\UndoManufacturePreparationMove;
use App\Actions\Production\ManufactureTaskSession\CloseManufactureTaskSession;
use App\Actions\Production\ManufactureTaskSession\ContinueManufactureTaskSessionAfterShift;
use App\Actions\Production\ManufactureBreak\StartManufactureBreak;
use App\Actions\Production\ManufactureTaskSession\StartManufactureNonProductiveSession;
use App\Actions\Production\ManufactureTaskSession\AddManufactureDevelopmentTime;
use App\Actions\Production\ManufactureTaskSession\AddMissedManufactureTaskSession;
use App\Actions\Production\Artisan\SetArtisanDevelopmentOnTablet;
use App\Actions\Production\Production\UpdateManufacturePreparationReasons;
use App\Actions\Production\Production\UpdateProductionMixBatchSizes;
use App\Actions\Production\ManufactureBreak\EndManufactureBreak;
use App\Actions\Production\ManufactureBreak\CorrectManufactureBreakEnd;
use App\Actions\Production\ManufactureTaskSession\StartManufactureTaskSession;
use App\Actions\Production\JobOrderItemTask\AssignJobOrderItemTask;
use App\Actions\Production\JobOrderItemTask\SplitJobOrderItemTask;
use App\Actions\Production\MaterialRequest\AssignMaterialsChecker;
use App\Actions\Production\MaterialRequest\SubmitMaterialsCheck;
use App\Actions\Production\MaterialRequest\CancelProductionMaterialRequestItem;
use App\Actions\Production\MaterialRequest\StoreManualProductionMaterialRequest;
use App\Actions\Production\MaterialRequest\UpdateProductionMaterialRequestItem;
use App\Actions\Production\DropPoint\StoreProductionDropPoint;
use App\Actions\Production\DropPoint\UpdateProductionDropPoint;
use App\Actions\Production\DropPoint\DeleteProductionDropPoint;
use App\Actions\Production\DropPoint\ReorderProductionDropPoints;
use App\Actions\Production\JobOrderItemTask\CombineJobOrderItemTasks;
use App\Actions\Production\JobOrderItemTask\SeparateJobOrderItemTasks;
use App\Actions\Production\JobOrder\UpdateJobOrder;
use App\Actions\Production\ManufactureTask\StoreManufactureTask;
use App\Actions\Production\ManufactureTask\UpdateManufactureTask;
use App\Actions\Production\RawMaterial\ImportRawMaterial;
use App\Actions\Production\RawMaterial\StoreRawMaterial;
use App\Actions\Production\RawMaterial\UpdateRawMaterial;
use App\Actions\Reviews\ApproveReview;
use App\Actions\Reviews\DeleteReview;
use App\Actions\Reviews\GetReviewCustomers;
use App\Actions\Reviews\RejectReview;
use App\Actions\Reviews\ReviewReply\DeleteReviewReply;
use App\Actions\Reviews\ReviewReply\StoreReviewReply;
use App\Actions\Reviews\ReviewReply\UpdateReviewReply;
use App\Actions\Reviews\UpdateReview;
use App\Actions\SupplyChain\Supplier\PurchaseOrderImport\ImportSupplierPurchaseOrders;
use App\Actions\SupplyChain\Supplier\PurchaseOrderImport\PreviewSupplierPurchaseOrderImport;
use App\Actions\SupplyChain\Supplier\DeactivateSupplier;
use App\Actions\SupplyChain\Supplier\ReactivateSupplier;
use App\Actions\SupplyChain\Supplier\SetSuppliersRelationshipContact;
use App\Actions\SupplyChain\Supplier\StoreSupplier;
use App\Actions\SupplyChain\Supplier\UpdateSupplier;
use App\Actions\SupplyChain\SupplierPortalContact\StoreSupplierPortalEmail;
use App\Actions\SupplyChain\SupplierSubmission\DecideSupplierSubmission;
use App\Actions\SupplyChain\SupplierSubmission\ReportSupplierProductCannotMake;
use App\Actions\SupplyChain\SupplierSubmission\WithdrawSupplierProductCannotMake;
use App\Actions\SupplyChain\SupplierSubmission\UpdateSupplierPortalSettings;
use App\Actions\SupplyChain\SupplierShareLink\RevokeSupplierShareLink;
use App\Actions\SupplyChain\SupplierShareLink\StoreSupplierShareLink;
use App\Actions\SupplyChain\SupplierProduct\ImportSupplierProducts;
use App\Actions\SupplyChain\SupplierProduct\CopySupplierProductsToSupplier;
use App\Actions\SupplyChain\SupplierProduct\BulkUpdateSupplierProductsMinimumCartonOrder;
use App\Actions\SupplyChain\SupplierProduct\BulkUpdateSupplierProductsState;
use App\Actions\SupplyChain\SupplierProduct\RepairSupplierProductsSupplier;
use App\Actions\SupplyChain\SupplierProduct\MoveSupplierProductsToSupplier;
use App\Actions\SupplyChain\SupplierProduct\CheckSupplierProductForm;
use App\Actions\SupplyChain\SupplierProduct\StoreSupplierProductFromForm;
use App\Actions\SupplyChain\SupplierProduct\Upload\CancelSupplierProductUpload;
use App\Actions\SupplyChain\SupplierProduct\Upload\ConfirmSupplierProductUpload;
use App\Actions\SupplyChain\SupplierProduct\Upload\SetSupplierProductUploadNewDraft;
use App\Actions\SupplyChain\SupplierProduct\Upload\UpdateSupplierProductUploadRecord;
use App\Actions\SupplyChain\DepositRequest\StoreAgentMoneyRequest;
use App\Actions\SupplyChain\DepositRequest\StoreAgentMoneyRequestExpense;
use App\Actions\SupplyChain\DepositRequest\SkipAgentMoneyRequestLine;
use App\Actions\Procurement\OrgAgent\UpdateOrgAgentFeePercentage;
use App\Actions\SupplyChain\Agent\UpdateAgentMonthlyBilling;
use App\Actions\SupplyChain\AgentMonthlyInvoice\IssueAgentCommissionInvoiceNow;
use App\Actions\SupplyChain\AgentMonthlyInvoice\MarkAgentMonthlyInvoicePaid;
use App\Actions\Procurement\OrgAgent\UpdateOrgAgentChoPenaltyPercentage;
use App\Actions\SupplyChain\DepositRequest\CancelAgentMoneyRequest;
use App\Actions\SupplyChain\DepositRequest\RemindAgentMoneyRequest;
use App\Actions\SupplyChain\DepositRequest\ApproveAgentMoneyRequest;
use App\Actions\SupplyChain\DepositRequest\RejectAgentMoneyRequest;
use App\Actions\SupplyChain\DepositRequest\PayAgentMoneyRequest;
use App\Actions\SupplyChain\DepositRequest\PayAgentMoneyRequests;
use App\Actions\SupplyChain\DepositRequest\PayAgentMoneyRequestsFromBank;
use App\Actions\SupplyChain\DepositRequest\DismissAgentMoneyBankLine;
use App\Actions\SupplyChain\DepositRequest\UndoAgentMoneyBankTransfer;
use App\Actions\SupplyChain\Supplier\UpdateSupplierAdvancePercentage;
use App\Actions\SupplyChain\Supplier\UpdateSupplierAgentFeePercentage;
use App\Actions\SupplyChain\Supplier\UpdateSupplierPaymentRoute;
use App\Actions\GoodsIn\StockDelivery\AcknowledgeStockDeliveriesCostingReminder;
use App\Actions\SupplyChain\SupplierProduct\UpdateSupplierProduct;
use App\Actions\SupplyChain\SupplierProduct\UploadImagesToSupplierProduct;
use App\Actions\SupplyChain\SupplierProduct\DeleteImageFromSupplierProduct;
use App\Actions\SysAdmin\Group\UpdateGroupSettings;
use App\Actions\SysAdmin\Guest\DeleteGuest;
use App\Actions\SysAdmin\Guest\StoreGuest;
use App\Actions\SysAdmin\Guest\UpdateGuest;
use App\Actions\SysAdmin\Organisation\UpdateOrganisation;
use App\Actions\SysAdmin\User\DeleteUserAccessToken;
use App\Actions\SysAdmin\User\StoreUserFromEmployee;
use App\Actions\UI\Notification\MarkAllNotificationAsRead;
use App\Actions\UI\Notification\MarkNotificationAsRead;
use App\Actions\UI\Notification\MarkNotificationAsUnread;
use App\Actions\UI\Profile\RecordRailClick;
use App\Actions\UI\Profile\RecordSecondStepPrompt;
use App\Actions\UI\Profile\RecordUiUsage;
use App\Actions\DevOps\StaffApps\RecordVerbaWebAppVisit;
use App\Actions\UI\Profile\UpdateProfile;
use App\Actions\Web\Crawl\StopCrawlFromCrawler;
use App\Actions\Web\Crawl\StoreCrawl;
use App\Actions\Web\Crawl\SaveCrawlSchedule;
use App\Actions\Web\Crawl\DeleteCrawlSchedule;
use App\Actions\Web\Crawl\AskWebmastersToFixSiteAuditIssue;
use App\Actions\Web\Crawl\StartSiteAudit;
use App\Actions\Web\Seo\AcceptSeoContentSuggestion;
use App\Actions\Web\Seo\CheckSeoKeywordsNow;
use App\Actions\Web\Seo\DeleteSeoAiPrompt;
use App\Actions\Web\Seo\DeleteSeoCompetitor;
use App\Actions\Web\Seo\DeleteSeoContentBrief;
use App\Actions\Web\Seo\DismissSeoContentSuggestion;
use App\Actions\Web\Seo\RequestSeoContentSuggestions;
use App\Actions\Web\Seo\RetrySeoContentBrief;
use App\Actions\Web\Seo\DeleteSeoTrackedKeyword;
use App\Actions\Web\Seo\DeleteSeoTrackedKeywords;
use App\Actions\Web\Seo\RunSeoAiVisibility;
use App\Actions\Web\Seo\RunSeoBacklinkFetch;
use App\Actions\Web\Seo\RunSeoRankChecks;
use App\Actions\Web\Seo\StartSeoAudit;
use App\Actions\Web\Seo\StoreSeoSite;
use App\Actions\Web\Seo\ToggleSeoKeywordWatch;
use App\Actions\Web\SearchConsole\ConnectSeoSiteSearchConsole;
use App\Actions\Web\SearchConsole\DisconnectSeoSiteSearchConsole;
use App\Actions\Web\Seo\ConnectSeoSiteGa4;
use App\Actions\Web\Seo\DisconnectSeoSiteGa4;
use App\Actions\Web\Seo\ToggleSeoReportSubscription;
use App\Actions\Web\Seo\UpdateSeoAiBrandNames;
use App\Actions\Web\Seo\UpdateSeoAiPrompt;
use App\Actions\Web\Seo\UpdateSeoApiBudget;
use App\Actions\Web\Seo\StoreSeoAiPrompt;
use App\Actions\Web\Seo\StoreSeoCompetitor;
use App\Actions\Web\Seo\UpdateSeoCompetitor;
use App\Actions\Web\Seo\StoreSeoContentBrief;
use App\Actions\Web\Seo\StoreSeoTrackedKeyword;
use App\Actions\Web\Seo\StoreFamilySeoReview;
use App\Actions\Web\Seo\ImplementFamilySeoSuggestion;
use App\Actions\Web\Seo\UndoFamilySeoSuggestion;
use App\Actions\Web\Seo\UpdateSeoSite;
use App\Actions\Web\Seo\ValidateFamilySeoReview;
use App\Actions\Web\Seo\StoreProductSeoReview;
use App\Actions\Web\Seo\ImplementProductSeoSuggestion;
use App\Actions\Web\Seo\UndoProductSeoSuggestion;
use App\Actions\Web\Seo\ValidateProductSeoReview;
use App\Actions\Catalogue\Product\CheckProductWebpage;
use App\Actions\Catalogue\ProductCategory\CheckFamilyWebpage;
use App\Actions\Masters\MasterAsset\UpdateMasterProductInformation;
use App\Actions\Web\Seo\StoreSeoTrackedKeywords;
use App\Actions\Web\Seo\StoreSeoKeywordTag;
use App\Actions\Web\Seo\UpdateSeoKeywordTag;
use App\Actions\Web\Seo\DeleteSeoKeywordTag;
use App\Actions\Web\Seo\SetSeoKeywordTags;
use App\Actions\Web\Seo\UpdateSeoTrackedKeyword;
use App\Actions\Web\WebsiteNotFoundPath\UpdateWebsiteNotFoundPathIgnored;
use App\Actions\Web\Announcement\DeleteAnnouncement;
use App\Actions\Web\Announcement\PublishAnnouncement;
use App\Actions\Web\Announcement\ResetAnnouncement;
use App\Actions\Web\Announcement\StoreAnnouncement;
use App\Actions\Web\Announcement\ToggleAnnouncement;
use App\Actions\Web\Announcement\UpdateAnnouncement;
use App\Actions\Web\Announcement\UploadImagesToAnnouncement;
use App\Actions\Web\WebsiteDialog\DeleteWebsiteDialog;
use App\Actions\Web\WebpageAbTest\StartWebpageAbTest;
use App\Actions\Web\WebsiteFeaturedLine\ConfirmWebsiteHomepageBanners;
use App\Actions\Web\WebsiteFeaturedLine\DeleteWebsiteFeaturedLineOverride;
use App\Actions\Web\WebsiteFeaturedLine\StoreWebsiteFeaturedLineOverride;
use App\Actions\Web\WebpageAbTest\StopWebpageAbTest;
use App\Actions\Web\WebpageAbTest\StoreWebpageAbTest;
use App\Actions\Web\WebsiteDialog\PublishWebsiteDialog;
use App\Actions\Web\WebsiteDialog\ResetWebsiteDialog;
use App\Actions\Web\WebsiteDialog\StoreWebsiteDialog;
use App\Actions\Web\WebsiteDialog\ToggleWebsiteDialog;
use App\Actions\Web\WebsiteDialog\UpdateWebsiteDialog;
use App\Actions\Web\WebsiteDialog\UploadImagesToWebsiteDialog;
use App\Actions\Web\Banner\DeleteBanner;
use App\Actions\Web\Banner\PublishBanner;
use App\Actions\Web\Banner\SetSnapshotToBanner;
use App\Actions\Web\Banner\ShutdownBanner;
use App\Actions\Web\Banner\StoreBanner;
use App\Actions\Web\Banner\UpdateBanner;
use App\Actions\Web\Banner\UpdateUnpublishedBannerSnapshot;
use App\Actions\Web\Banner\UploadImagesToBanner;
use App\Actions\Web\ModelHasContent\DeleteModelHasContent;
use App\Actions\Web\ModelHasContent\StoreModelHasContent;
use App\Actions\Web\ModelHasContent\UpdateModelHasContent;
use App\Actions\Web\ModelHasWebBlocks\BulkUpdateModelHasWebBlocks;
use App\Actions\Web\ModelHasWebBlocks\DeleteModelHasWebBlocks;
use App\Actions\Web\ModelHasWebBlocks\DuplicateModelHasWebBlock;
use App\Actions\Web\ModelHasWebBlocks\StoreModelHasWebBlock;
use App\Actions\Web\ModelHasWebBlocks\UpdateModelHasWebBlocks;
use App\Actions\Web\ModelHasWebBlocks\ReplaceModelHasWebBlockContent;
use App\Actions\Web\ModelHasWebBlocks\UploadImagesToModelHasWebBlocks;
use App\Actions\Web\ModelHasWebBlocks\UploadVideoToModelHasWebBlocks;
use App\Actions\Web\ModelHasWebBlocks\ImportSocialVideoToModelHasWebBlocks;
use App\Actions\Web\Redirect\DeleteRedirect;
use App\Actions\Web\Redirect\StoreRedirectFromWebpage;
use App\Actions\Web\Redirect\StoreRedirectFromWebsite;
use App\Actions\Web\Redirect\UpdateRedirect;
use App\Actions\Web\WebLayoutTemplate\ApplyWebLayoutTemplate;
use App\Actions\Web\WebLayoutTemplate\DeleteWebLayoutTemplate;
use App\Actions\Web\WebLayoutTemplate\StoreWebLayoutTemplate;
use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Actions\Web\Webpage\CancelWebpagePublishSchedule;
use App\Actions\Web\Webpage\DeleteWebpage;
use App\Actions\Web\Webpage\PublishWebpage;
use App\Actions\Web\Webpage\ScheduleWebpagePublish;
use App\Actions\Web\Webpage\UpdateWebpagePageStyle;
use App\Actions\Web\Webpage\RepairWebpageBase64File;
use App\Actions\Web\Webpage\ReorderWebBlocks;
use App\Actions\Web\Webpage\SetBlogWebpagesCategoryBulk;
use App\Actions\Web\Webpage\SetWebpageOfflineBulk;
use App\Actions\Web\Webpage\StoreWebpage;
use App\Actions\Web\Webpage\UpdateWebpage;
use App\Actions\Web\Webpage\LockWebpage;
use App\Actions\Web\Webpage\UnlockWebpage;
use App\Actions\Web\Webpage\RequestWebpageEditAccess;
use App\Actions\Web\Webpage\ApproveWebpageEditAccess;
use App\Actions\Web\Webpage\DeclineWebpageEditAccess;
use App\Actions\Web\Webpage\LockMasterFamilyWebpages;
use App\Actions\Web\Webpage\UnlockMasterFamilyWebpages;
use App\Http\Middleware\EnsurePrintStationsAreAvailable;
use App\Http\Middleware\EnsureWebpageIsNotLocked;
use App\Actions\Web\Webpage\WebpageWorkshopCheckWebBlock;
use App\Actions\Web\Website\AutosaveWebsiteMarginal;
use App\Actions\Web\Website\BreakWebsiteCache;
use App\Actions\Web\Website\LaunchWebsite;
use App\Actions\Web\Website\LlmsTxt\StoreLlmsTxt;
use App\Actions\Web\Website\PublishWebsiteMarginal;
use App\Actions\Web\Website\PublishWebsiteProductTemplate;
use App\Actions\Web\Website\StoreWebsite;
use App\Actions\Web\Website\UpdateWebsite;
use App\Actions\Web\Website\UploadImagesToWebsite;
use App\Actions\Helpers\Ticket\DeleteTicket;
use App\Actions\Helpers\TicketProject\AssignWorkToProject;
use App\Actions\Helpers\TicketProject\AttachWorkToProject;
use App\Actions\Helpers\TicketProject\StoreTicketProject;
use App\Actions\Helpers\TicketProject\StoreTicketProjectUpdate;
use App\Actions\Helpers\TicketProject\UpdateTicketProjectUpdate;
use App\Actions\Helpers\TicketProject\DeleteTicketProjectUpdate;
use App\Actions\Helpers\TicketProject\StoreTicketProjectFile;
use App\Actions\Helpers\TicketProject\DeleteTicketProjectFile;
use App\Actions\Helpers\TicketProject\UpdateTicketProject;
use App\Actions\Helpers\Ticket\RateTicket;
use App\Actions\Helpers\Ticket\StoreTicket;
use App\Actions\Helpers\Ticket\StoreTicketComment;
use App\Actions\Helpers\Ticket\UpdateTicketComment;
use App\Actions\Helpers\Ticket\UpdateTicketContent;
use App\Actions\Helpers\Ticket\UpdateTicketDeployComment;
use App\Actions\Helpers\Ticket\ToggleTicketCommentVisibility;
use App\Actions\Helpers\Ticket\TranslateTicketText;
use App\Actions\Helpers\Ticket\DeleteTicketComment;
use App\Actions\Helpers\Ticket\UpdateTicket;
use App\Actions\Helpers\Ticket\SyncTicketCollaborators;
use App\Actions\Helpers\Ticket\StoreTicketLink;
use App\Actions\Helpers\Ticket\DeleteTicketLink;
use App\Actions\Tasks\StoreStaffTaskTicketLink;
use App\Actions\Tasks\DeleteStaffTaskTicketLink;
use App\Actions\Helpers\Ticket\UpdateTicketPullRequest;
use App\Actions\SupplyChain\PackingSpec\PdfPackingSpec;
use App\Actions\SupplyChain\PackingSpec\ReturnPackingSpec;
use App\Actions\SupplyChain\PackingSpec\StorePackingSpec;
use App\Actions\SupplyChain\PackingSpec\UpdateAgentPackingSpecCutOff;
use App\Actions\SupplyChain\Agent\SkipAgentPossibleDuplicateSuppliers;
use App\Actions\SupplyChain\PackingSpec\UpdateSupplierProductPackingInstructions;
use App\Actions\SupplyChain\PackingSpec\VerifyPackingSpec;
use App\Actions\GoodsIn\StockDeliveryPackingCheck\CreateStockDeliveryPackingChecks;
use App\Actions\GoodsIn\StockDeliveryPackingCheck\RecordStockDeliveryPackingCheck;
use App\Actions\Chat\ChatSession\RecordAuraButtonClick;
use Illuminate\Support\Facades\Route;
use Laravel\Nightwatch\Http\Middleware\Sample;

Route::patch('/profile', UpdateProfile::class)->name('profile.update');
Route::post('/profile/rail-click', RecordRailClick::class)->name('profile.rail-click');
Route::post('/profile/second-step-prompt', RecordSecondStepPrompt::class)->middleware('throttle:30,1')->name('profile.second-step-prompt');
Route::post('video-upload-url', CreateVideoUploadUrl::class)->name('video_upload_url');
Route::post('video-uploads', ConvertVideoUpload::class)->name('video_uploads.store');
Route::patch('hosted-video/{hostedVideo:id}', UpdateHostedVideo::class)->name('hosted_video.update');
Route::post('hosted-video/{hostedVideo:id}/website/{website:id}/publish', PublishHostedVideoOnWebsite::class)->withoutScopedBindings()->name('hosted_video.website.publish');
Route::post('/profile/ui-usage', RecordUiUsage::class)->middleware([Sample::never(), 'throttle:30,1'])->name('profile.ui-usage');
Route::post('/profile/verba-web-app', RecordVerbaWebAppVisit::class)->middleware([Sample::never(), 'throttle:30,1'])->name('profile.verba-web-app');
Route::post('/chat/aura-button-click', RecordAuraButtonClick::class)->name('chat.aura-button-click');

Route::post('dashboard/break-cache', BreakDashboardTimeSeriesCache::class)->name('dashboard.break_cache');

Route::patch('notification/{notification}', MarkNotificationAsRead::class)->name('notifications.read');
Route::patch('notification/{notification}/unread', MarkNotificationAsUnread::class)->name('notifications.unread');
Route::patch('notifications', MarkAllNotificationAsRead::class)->name('notifications.all.read');
Route::post('costing-reminder', AcknowledgeStockDeliveriesCostingReminder::class)->name('costing_reminder.acknowledge');

Route::prefix('ticket')->name('ticket.')->group(function () {
    Route::post('/', StoreTicket::class)->name('store');
    Route::patch('{ticket:id}', UpdateTicket::class)->name('update')->whereNumber('ticket');
    Route::patch('{ticket:id}/project', [AssignWorkToProject::class, 'inTicket'])->name('project.update')->whereNumber('ticket');
    Route::patch('{ticket:id}/collaborators', SyncTicketCollaborators::class)->name('collaborators.update')->whereNumber('ticket');
    Route::patch('{ticket:id}/content', UpdateTicketContent::class)->name('content.update')->whereNumber('ticket');
    Route::patch('{ticket:id}/deploy-comment', UpdateTicketDeployComment::class)->name('deploy_comment.update')->whereNumber('ticket');
    Route::patch('{ticket:id}/pull-request', UpdateTicketPullRequest::class)->name('pull_request.update')->whereNumber('ticket');
    Route::post('{ticket:id}/comment', StoreTicketComment::class)->name('comment.store')->whereNumber('ticket');
    Route::patch('comment/{ticketComment:id}', UpdateTicketComment::class)->name('comment.update')->whereNumber('ticketComment');
    Route::patch('comment/{ticketComment:id}/visibility', ToggleTicketCommentVisibility::class)->name('comment.toggle_visibility')->whereNumber('ticketComment');
    Route::post('comment/{ticketComment:id}/translate', TranslateTicketText::class)->name('comment.translate')->whereNumber('ticketComment');
    Route::post('{ticket:id}/translate', [TranslateTicketText::class, 'inTicket'])->name('translate')->whereNumber('ticket');
    Route::delete('comment/{ticketComment:id}', DeleteTicketComment::class)->name('comment.delete')->whereNumber('ticketComment');
    Route::post('{ticket:id}/rate', RateTicket::class)->name('rate')->whereNumber('ticket');
    Route::post('{ticket:id}/link', StoreTicketLink::class)->name('link.store')->whereNumber('ticket');
    Route::delete('link/{ticketLink:id}', DeleteTicketLink::class)->name('link.delete')->whereNumber('ticketLink');
    Route::post('{ticket:id}/staff-task', StoreStaffTaskTicketLink::class)->name('staff_task.store')->whereNumber('ticket');
    Route::delete('{ticket:id}/staff-task/{staffTask:id}', DeleteStaffTaskTicketLink::class)->name('staff_task.delete')->whereNumber(['ticket', 'staffTask'])->withoutScopedBindings();
    Route::delete('{ticket:id}', DeleteTicket::class)->name('delete')->whereNumber('ticket');
});

Route::prefix('ticket-project')->name('ticket_project.')->group(function () {
    Route::post('/', StoreTicketProject::class)->name('store');
    Route::patch('{ticketProject:id}', UpdateTicketProject::class)->name('update')->whereNumber('ticketProject');
    Route::post('{ticketProject:id}/update', StoreTicketProjectUpdate::class)->name('update.store')->whereNumber('ticketProject');
    Route::patch('update/{ticketProjectUpdate:id}', UpdateTicketProjectUpdate::class)->name('update.update')->whereNumber('ticketProjectUpdate');
    Route::delete('update/{ticketProjectUpdate:id}', DeleteTicketProjectUpdate::class)->name('update.delete')->whereNumber('ticketProjectUpdate');
    Route::post('{ticketProject:id}/work', AttachWorkToProject::class)->name('work.attach')->whereNumber('ticketProject');
    Route::post('{ticketProject:id}/files', StoreTicketProjectFile::class)->name('files.store')->whereNumber('ticketProject');
    Route::delete('{ticketProject:id}/files/{media:ulid}', DeleteTicketProjectFile::class)->name('files.delete')->whereNumber('ticketProject')->withoutScopedBindings();
});

Route::prefix('employee/{employee:id}')->name('employee.')->group(function () {
    Route::post('create-user', StoreUserFromEmployee::class)->name('create_user');
    Route::post('attachment/attach', [AttachAttachmentToModel::class, 'inEmployee'])->name('attachment.attach');
    Route::delete('attachment/{attachment:id}/detach', [DetachAttachmentFromModel::class, 'inEmployee'])->name('attachment.detach')->withoutScopedBindings();
    Route::patch('', UpdateEmployee::class)->name('update');
    Route::delete('', DeleteEmployee::class)->name('.delete');
    Route::post('contracts', StoreEmployeeContract::class)->name('contracts.store');
    Route::post('contracts/preview', [PreviewContractLeaveBalances::class, 'inEmployee'])->name('contracts.preview_store');
});

Route::prefix('employee-contract/{contract:id}')->name('employee.contracts.')->group(function () {
    Route::patch('', UpdateEmployeeContract::class)->name('update');
    Route::delete('', DeleteEmployeeContract::class)->name('delete');
    Route::post('generate-balance', GenerateEmployeeLeaveBalance::class)->name('generate_balance');
    Route::post('preview', [PreviewContractLeaveBalances::class, 'inContract'])->name('preview');
});

Route::prefix('employee-leave-balance/{balance:id}')->name('employee.leave_balance.')->group(function () {
    Route::patch('adjustment', UpdateLeaveBalanceAdjustment::class)->name('adjustment');
});

Route::prefix('workplace/{workplace:id}')->name('workplace.')->group(function () {
    Route::patch('', UpdateWorkplace::class)->name('update');
    Route::delete('', DeleteWorkplace::class)->name('delete');
    Route::post('clocking-machine', StoreClockingMachine::class)->name('clocking_machine.store');
});

Route::prefix('position/{jobPosition:id}')->name('job_position.')->group(function () {
    Route::patch('', UpdateJobPosition::class)->name('update');
    Route::delete('', DeleteJobPosition::class)->name('delete');
});

Route::prefix('clocking-machine/{clockingMachine:id}')->name('clocking_machine..')->group(function () {
    Route::patch('', UpdateClockingMachine::class)->name('update');
    Route::delete('', DeleteClockingMachine::class)->name('delete');
});

Route::prefix('clocking-machine-coordinate-policy')->name('clocking-machine-coordinate-policy.')->group(function () {
    Route::post('', StoreClockingMachineCoordinatePolicy::class)->name('store');
    Route::patch('{policy:id}', UpdateClockingMachineCoordinatePolicy::class)->name('update');
    Route::delete('{policy:id}', DeleteClockingMachineCoordinatePolicy::class)->name('delete');
    Route::post('{policy:id}/rule', StoreClockingMachineCoordinatePolicyRule::class)->name('rule.store');
});

Route::prefix('clocking-machine-coordinate-policy-rule')->name('clocking-machine-coordinate-policy-rule.')->group(function () {
    Route::patch('{policyRule:id}', UpdateClockingMachineCoordinatePolicyRule::class)->name('update');
    Route::delete('{policyRule:id}', DeleteClockingMachineCoordinatePolicyRule::class)->name('delete');
});

Route::prefix('clocking-machine-qr-code')->name('clocking_machine_qr_code.')->group(function () {
    Route::patch('{clockingMachineQRCode:id}', UpdateClockingMachineQRCode::class)->name('update');
    Route::patch('{clockingMachineQRCode:id}/toggle-active', ToggleClockingMachineQRCodeActive::class)->name('toggle_active');
    Route::patch('{clockingMachineQRCode:id}/regenerate-hash', RegenerateClockingMachineQRCodeHash::class)->name('hash.regenerate');
});


Route::prefix('shipping-zone-schema')->name('shipping_zone_schema.')->group(function () {
    Route::patch('{shippingZoneSchema:id}', UpdateShippingZoneSchema::class)->name('update');
});

Route::prefix('shipping-zone')->name('shipping_zone.')->group(function () {
    Route::post('{shippingZoneSchema:id}/create', StoreShippingZone::class)->name('create');
    Route::patch('{shippingZone:id}', UpdateShippingZone::class)->name('update');
});

Route::patch('fulfilment/{fulfilment:id}', UpdateFulfilment::class)->name('fulfilment.update');
Route::patch('customer/{customer:id}', UpdateCustomer::class)->name('customer.update')->withoutScopedBindings();
Route::patch('customer/{customer:id}/credit-line', UpdateCustomerCreditLine::class)->name('customer.credit_line.update')->withoutScopedBindings();
Route::patch('credit-transaction/{customer:id}/increase', IncreaseCreditTransactionCustomer::class)->name('credit_transaction.increase')->withoutScopedBindings();
Route::patch('credit-transaction/{customer:id}/decrease', DecreaseCreditTransactionCustomer::class)->name('credit_transaction.decrease')->withoutScopedBindings();
Route::post('customer/{customer:id}/refund-balance-by-api', RefundCustomerBalanceByApi::class)->name('customer.refund_balance_by_api')->withoutScopedBindings();
Route::patch('customer/{customer:id}/credit-transaction', StoreCreditTransaction::class)->name('customer.credit-transaction.store')->withoutScopedBindings();
Route::patch('customer/delivery-address/{customer:id}', UpdateCustomerDeliveryAddress::class)->name('customer.delivery-address.update')->withoutScopedBindings();

Route::prefix('customer/{customer:id}/upcoming-transactions')->name('customer.upcoming_transactions.')->group(function () {
    Route::post('', StoreUpcomingTransaction::class)->name('store')->withoutScopedBindings();
});

Route::prefix('upcoming-transaction/{upcomingTransaction:id}')->name('upcoming_transaction.')->group(function () {
    Route::patch('', UpdateUpcomingTransaction::class)->name('update');
    Route::delete('', DeleteUpcomingTransaction::class)->name('delete');
});

Route::patch('master-product-category/{masterProductCategory:id}', UpdateMasterProductCategory::class)->name('master_product_category.update')->withoutScopedBindings();
Route::patch('master-product-category/{masterProductCategory:id}/clone-family', CloneFamilyAndProductsFromMaster::class)->name('master_product_category.clone-to-child-shops')->withoutScopedBindings();

Route::patch('master-product-category/{masterProductCategory:id}/translations', UpdateMasterProductCategoryTranslations::class)->name('master_product_categories.translations.update');
Route::patch('master-product-category/{masterProductCategory:id}/master-sub-department/parent', UpdateMasterSubDepartmentsMasterDepartment::class)->name('master_product_category.master_sub_department.parent.update');

Route::patch('master-product-category/{masterProductCategory:id}/related-assets', SyncMasterProductCategoryRelatedMasterAssets::class)->name('master_product_category.related_assets.sync')->withoutScopedBindings();
Route::patch('master-product-category/{masterProductCategory:id}/related-master-product-categories', SyncMasterProductCategoryRelatedMasterProductCategories::class)->name('master_product_category.related_master_product_categories.sync')->withoutScopedBindings();
Route::patch('master-product-category/{masterProductCategory:id}/families-order', ReorderMasterFamiliesInMasterDepartment::class)->name('master_product_category.families_order.update')->withoutScopedBindings();
Route::patch('product-category/{productCategory:id}/families-order', ReorderFamiliesInDepartment::class)->name('product_category.families_order.update')->withoutScopedBindings();

Route::patch('product-category/{productCategory:id}/related-products', SyncProductCategoryRelatedProducts::class)->name('product_category.related_products.sync')->withoutScopedBindings();
Route::post('mcp-change/{mcpChange:id}/revert', RevertMcpChange::class)->name('mcp_change.revert');
Route::patch('product-category/{productCategory:id}/related-product-categories', SyncProductCategoryRelatedProductCategories::class)->name('product_category.related_product_categories.sync')->withoutScopedBindings();

Route::patch('master-product-category/{masterProductCategory:id}/reorder-index', UpdateMasterAssetIndex::class)->name('master_product_category.reorder_index');
Route::patch('product-category/{productCategory:id}/reorder-index', UpdateProductIndex::class)->name('product_category.reorder_index');

Route::prefix('stock-family')->name('stock-family.')->group(function () {
    Route::patch('{stockFamily:id}/update', UpdateStockFamily::class)->name('update');
    Route::post('', StoreStockFamily::class)->name('store');
    Route::post('{stockFamily:id}/stock', [StoreStock::class, 'inStockFamily'])->name('stock.store');
});

Route::name('stock.')->prefix('/stock')->group(function () {
    Route::post('/', StoreStock::class)->name('store');
    Route::patch('/{stock:id}', UpdateStock::class)->name('update');
    Route::patch('/{stock:id}/label-mandatory-information', UpdateStockLabelMandatoryInformation::class)->name('label_mandatory_information.update');
    Route::patch('/{stock:id}/supplier-product/{supplierProduct:id}/set-preferred', SetStockPreferredSupplierProduct::class)->name('supplier_product.set_preferred')->withoutScopedBindings();
});

Route::post('master-shop', StoreMasterShop::class)->name('master_shop.store');

Route::prefix('master-shops/{masterShop:id}')->as('master_shops.')->group(function () {
    Route::patch('/', UpdateMasterShop::class)->name('update');
    Route::patch('price-exchange', UpdateMasterShopPriceExchange::class)->name('price_exchange.update');
    Route::post('master-department', StoreMasterDepartment::class)->name('master_department.store');
    Route::post('master-sub-department', StoreMasterSubDepartment::class)->name('master_sub_department.store');
    Route::post('master-family', StoreMasterFamily::class)->name('master_family.store');
    Route::post('master-collection', StoreMasterCollection::class)->name('master_collection.store');
});

Route::prefix('master-product-category/{masterProductCategory:id}')->name('master_product_category.')->group(function () {
    Route::post('upload-images', UploadImagesToMasterProductCategory::class)->name('upload_images');
    Route::post('lock-webpages', LockMasterFamilyWebpages::class)->name('lock_webpages');
    Route::post('unlock-webpages', UnlockMasterFamilyWebpages::class)->name('unlock_webpages');
    Route::post('attach-images', [AttachImagesToModel::class, 'inMasterProductCategory'])->name('attach_images');
    Route::patch('update-images', UpdateMasterProductCategoryImages::class)->name('update_images');
    Route::delete('delete-images/{media:id}', DeleteImageFromMasterProductCategory::class)->name('delete_images')->withoutScopedBindings();
    Route::post('master-collection', [StoreMasterCollection::class, 'inMasterProductCategory'])->name('master_collection.store');
    Route::post('master-collection/{masterCollection:id}/attach', AttachMasterCollectionToModel::class)->name('master_collection.attach');
    Route::delete('master-collection/{masterCollection:id}/detach', DetachMasterCollectionFromModel::class)->name('master_collection.detach');
});

Route::prefix('master-collection/{masterCollection:id}')->name('master_collection.')->group(function () {
    Route::post('attach-models', AttachModelsToMasterCollection::class)->name('attach-models');
    Route::patch('products-order', ReorderMasterProductsInMasterCollection::class)->name('products_order.update');
    Route::patch('families-order', ReorderMasterFamiliesInMasterCollection::class)->name('families_order.update');
    Route::delete('detach-models', DetachMasterModelFromMasterCollection::class)->name('detach-models');
    Route::delete('delete', DeleteMasterCollection::class)->name('delete');
    Route::patch('update', UpdateMasterCollection::class)->name('update');
    Route::post('attach-parents', AttachMultipleParentsToAMasterCollection::class)->name('attach_parents');

    Route::post('upload-images', UploadImagesToMasterCollection::class)->name('upload_images');
    Route::post('attach-images', [AttachImagesToModel::class, 'inMasterCollection'])->name('attach_images');
    Route::patch('update-images', UpdateMasterCollectionImages::class)->name('update_images');
    Route::delete('delete-images/{media:id}', DeleteImageFromMasterCollection::class)->name('delete_images')->withoutScopedBindings();
});

Route::prefix('master-family/{masterFamily:id}')->name('master_family.')->group(function () {
    Route::post('store-assets', StoreMasterProductFromTradeUnits::class)->name('store-assets');
    Route::post('clone-to-other-store', CloneMasterAssetToOtherShop::class)->name('clone_to_other_store');
    Route::post('/move-products', UpdateMultipleMasterProductsFamily::class)->name('bulk_add_family');
});

Route::prefix('master-asset/{masterAsset:id}')->name('master_asset.')->group(function () {
    Route::patch('update', UpdateMasterAsset::class)->name('update');
    Route::patch('update-prices', UpdateMasterAssetPrices::class)->name('prices.update');
    Route::patch('update-main-prices', UpdateMasterAssetMainPrices::class)->name('main_prices.update');
    Route::patch('partner-prices', UpdateMasterAssetPartnerPrices::class)->name('partner_prices.update');
    Route::patch('repair-trade-units', RepairMasterAssetTradeUnitsToChildren::class)->name('repair_mismatch_trade_units');
    Route::post('fix-anomalies', FixMasterAssetAnomaliesFromMaster::class)->name('fix_anomalies');
    Route::patch('information', UpdateMasterProductInformation::class)->name('information.update');
    Route::post('copy-to-master-shop', CopyMasterAssetToMasterShop::class)->name('copy_to_master_shop');
    Route::post('kill-rebel/{product:id}', KillMasterAssetRebelProduct::class)->name('kill_rebel')->withoutScopedBindings();
    Route::post('kill-all-rebels', KillAllMasterAssetRebelProducts::class)->name('kill_all_rebels');
    Route::patch('update-images', UpdateMasterProductImages::class)->name('update_images');
    Route::post('upload-images', UploadImagesToMasterProduct::class)->name('upload_images');
    Route::post('upload-audio', UploadAudioToMasterProduct::class)->name('upload_audio');
    Route::delete('delete-images/{media:id}', DeleteImageFromMasterProduct::class)->name('delete_images')->withoutScopedBindings();
    Route::patch('media/{media:id}/alt', UpdateMasterAssetImageAlt::class)->name('update_image_alt')->withoutScopedBindings();
});

Route::patch('master-asset/bulk-update', UpdateBulkMasterProduct::class)->name('master_asset.bulk_update');
Route::patch('master-asset/bulk-update-prices', UpdateBulkMasterAssetsPrices::class)->name('master_asset.prices.bulk_update');
Route::patch('master-asset/update-prices-from-list', UpdateMasterAssetsPricesFromList::class)->name('master_asset.prices.update_from_list');
Route::patch('master-asset-price-tip/{masterAssetPriceTip:id}/dismiss', DismissMasterAssetPriceTip::class)->name('master_asset_price_tip.dismiss');
Route::post('competitor', StoreCompetitor::class)->name('competitor.store');
Route::patch('competitor/{competitor:id}', UpdateCompetitor::class)->name('competitor.update');
Route::post('competitor/{competitor:id}/refresh-intel', RefreshCompetitorIntel::class)->name('competitor.refresh_intel');
Route::post('master-asset/{masterAsset:id}/search-competitors', SearchCompetitorsForMasterAsset::class)->name('master_asset.search_competitors');
Route::post('competitor/{competitor:id}/price-check', StoreCompetitorPriceCheck::class)->name('competitor.price_check.store');
Route::patch('master-asset-competitor-product/{masterAssetCompetitorProduct:id}/review', ReviewMasterAssetCompetitorProduct::class)->name('master_asset_competitor_product.review');

Route::patch('products/{product:id}/repair-trade-units-to-master-product', SyncProductTradeUnitsToMasterAsset::class)->name('products.repair_mismatch_trade_units');

Route::prefix('department/{productCategory:id}')->name('department.')->group(function () {
    Route::post('sub-department', StoreSubDepartment::class)->name('sub_department.store');
});

Route::prefix('mater-department/{masterDepartment:id}')->group(function () {
    Route::post('master-sub-department', [StoreMasterSubDepartment::class, 'inMasterDepartment'])->name('master_sub_department.store');
    Route::post('master-family', [StoreMasterFamily::class, 'inMasterDepartment'])->name('master_family.store');
});

Route::prefix('master-sub-department/{masterSubDepartment:id}')->name('master-sub-department.')->group(function () {
    Route::post('master-family', [StoreMasterFamily::class, 'inMasterSubDepartment'])->name('master_family.store');
    Route::post('families/attach', AttachMasterFamiliesToMasterSubDepartment::class)->name('families.attach');
    Route::delete('family/{family:id}/detach', DetachFamilyToMasterSubDepartment::class)->name('family.detach')->withoutScopedBindings();
});

Route::prefix('/product_category/{productCategory:id}')->name('product_category.')->group(function () {
    Route::patch('update', UpdateProductCategory::class)->name('update');
    Route::post('translation-review', [RecordTranslationReview::class, 'inProductCategory'])->name('translation_review.store');
    Route::get('text-versions', [GetCatalogueTextVersions::class, 'inProductCategory'])->name('text_versions.index');
    Route::post('text-versions/{version}/restore', [RestoreCatalogueTextVersion::class, 'inProductCategory'])->name('text_versions.restore')->withoutScopedBindings();
    Route::post('translate-from-master', [TranslateFromMaster::class, 'inProductCategory'])->name('translate_from_master');
    Route::delete('delete', DeleteProductCategory::class)->name('delete');
    Route::post('upload-images', UploadImagesToProductCategory::class)->name('upload_images');
    Route::patch('update-images', UpdateProductCategoryImages::class)->name('update_images');
    Route::delete('delete-images/{media:id}', DeleteImageFromProductCategory::class)->name('delete_images')->withoutScopedBindings();
});

Route::post('review/reply/store', StoreReviewReply::class)->name('review.reply.store');
Route::patch('review/reply/{reviewReply:id}/update', UpdateReviewReply::class)->name('review.reply.update');
Route::delete('review/reply/{reviewReply:id}/delete', DeleteReviewReply::class)->name('review.reply.delete');
Route::get('review/customers/{productCategory:id}', GetReviewCustomers::class)->name('review.customers');
Route::get('review/customers/product/{product:id}', [GetReviewCustomers::class, 'asControllerProduct'])->name('review.customers.product');
Route::get('review/customers/shop/{shop:id}', [GetReviewCustomers::class, 'asControllerShop'])->name('review.customers.shop');
Route::patch('review/{review:id}/update', UpdateReview::class)->name('review.update');
Route::patch('review/{review:id}/approve', ApproveReview::class)->name('review.approve');
Route::patch('review/{review:id}/reject', RejectReview::class)->name('review.reject');
Route::delete('review/{review:id}/delete', DeleteReview::class)->name('review.delete');

Route::prefix('sub-department/{productCategory:id}')->name('sub-department.')->group(function () {
    Route::post('family', [StoreProductCategory::class, 'inSubDepartment'])->name('family.store');
});
Route::prefix('sub-department/{subDepartment:id}')->name('sub-department.')->group(function () {
    Route::post('families/attach', AttachFamiliesToSubDepartment::class)->name('families.attach');
    Route::delete('family/{family:id}/detach', DetachFamilyToSubDepartment::class)->name('family.detach')->withoutScopedBindings();
});

Route::delete('portfolio/{portfolio:id}', DeletePortfolio::class)->name('portfolio.delete');
Route::patch('portfolio/{portfolio:id}', UpdatePortfolio::class)->name('portfolio.update')->withoutScopedBindings();

Route::post('checkout-abandonment/{checkoutAbandonment:id}/send-reminder', SendAbandonedCheckoutReminder::class)->name('checkout_abandonment.send_reminder');

Route::post('portfolio/{portfolio:id}/match-to-existing-shopify-product', MatchPortfolioToCurrentShopifyProduct::class)->name('portfolio.match_to_existing_shopify_product');
Route::post('portfolio/{portfolio:id}/store-new-shopify-product', StoreNewProductToCurrentShopify::class)->name('portfolio.store_new_shopify_product');
Route::post('{customerSalesChannel:id}/shopify-batch-upload', CreateNewBulkPortfoliosToShopify::class)->name('shopify.batch_upload')->withoutScopedBindings();
Route::post('{customerSalesChannel:id}/shopify-batch-match', MatchBulkPortfoliosToCurrentShopifyProduct::class)->name('shopify.batch_match')->withoutScopedBindings();

Route::patch('{customerSalesChannel:id}/check', CheckCustomerSalesChannel::class)->name('customer_sales_channel.check')->withoutScopedBindings();

Route::name('org.')->prefix('org/{organisation:id}')->group(function () {
    Route::post('google-drive.authorize', [AuthorizeClientGoogleDrive::class, 'authorize'])->name('google_drive.authorize');
    Route::patch('settings', UpdateOrganisation::class)->name('settings.update');
    Route::post('pallet-movement', StoreManualPalletMovement::class)->name('pallet_movement.store');
    Route::post('pallet-count', StorePalletCount::class)->name('pallet_count.store');
    Route::patch('pallet-ledger-settings', UpdatePalletLedgerSettings::class)->name('pallet_ledger_settings.update');

    Route::post('employee', StoreEmployee::class)->name('employee.store');
    Route::post('calendar-event', StoreCalendarEvent::class)->name('calendar_event.store');
    Route::post('position', StoreJobPosition::class)->name('jon_position.store');
    Route::post('working-place', StoreWorkplace::class)->name('workplace.store');
    Route::post('clocking-machine', [StoreClockingMachine::class, 'inOrganisation'])->name('clocking-machine.store');

    Route::post('supplier', [StoreSupplier::class, 'inOrganisation'])->name('supplier.store');
    Route::post('supplier/{supplier:id}/supplier-products/copy', CopySupplierProductsToSupplier::class)->name('supplier.supplier_products.copy')->withoutScopedBindings();
    Route::post('supplier/{supplier:id}/supplier-products/repair', RepairSupplierProductsSupplier::class)->name('supplier.supplier_products.repair')->withoutScopedBindings();
    Route::post('org-supplier/from-supplier/{supplier:id}', [StoreOrgSupplier::class, 'inOrganisation'])->name('org_supplier.store')->withoutScopedBindings();
    Route::post('stock-delivery-service-invoice', StoreStockDeliveryServiceInvoice::class)->name('stock_delivery_service_invoice.store');
    Route::patch('org-supplier-product/{orgSupplierProduct:id}/agent-details', UpdateOrgSupplierProductAgentDetails::class)->name('org_supplier_product.agent_details.update')->withoutScopedBindings();
    Route::post('org-supplier-product/{orgSupplierProduct:id}/cannot-make', ReportSupplierProductCannotMake::class)->name('org_supplier_product.cannot_make')->withoutScopedBindings();
    Route::post('org-supplier-product/{orgSupplierProduct:id}/cannot-make/withdraw', WithdrawSupplierProductCannotMake::class)->name('org_supplier_product.cannot_make.withdraw')->withoutScopedBindings();
    Route::post('agent-supplier-product/{supplierProduct:id}/set-preferred', SetAgentSupplierProductPreferred::class)->name('agent_supplier_product.set_preferred')->withoutScopedBindings();
    Route::patch('agent-supplier/{supplier:id}/family/{stockFamily:id}', UpdateAgentSupplierStockFamily::class)->name('agent_supplier.family.update')->withoutScopedBindings();
    Route::patch('agent-supplier/{supplier:id}/contacts', UpdateAgentSupplierContacts::class)->name('agent_supplier.contacts.update')->withoutScopedBindings();
    Route::patch('org-supplier-product/{orgSupplierProduct:id}/supplier-contacts', UpdateOrgSupplierProductSupplierContacts::class)->name('org_supplier_product.supplier_contacts.update')->withoutScopedBindings();
    Route::patch('org-supplier-product/{orgSupplierProduct:id}/carton-weights', UpdateOrgSupplierProductCartonWeights::class)->name('org_supplier_product.carton_weights.update')->withoutScopedBindings();
    Route::patch('org-supplier-product/{orgSupplierProduct:id}/stock/{stock:id}/carton-barcode', UpdateOrgSupplierProductCartonBarcode::class)->name('org_supplier_product.carton_barcode.update')->withoutScopedBindings();
    Route::post('org-supplier-product/{orgSupplierProduct:id}/packing-spec', StorePackingSpec::class)->name('org_supplier_product.packing_spec.store')->withoutScopedBindings();
    Route::patch('org-supplier-product/{orgSupplierProduct:id}/packing-instructions', UpdateSupplierProductPackingInstructions::class)->name('org_supplier_product.packing_instructions.update')->withoutScopedBindings();
    Route::post('org-supplier-product/{orgSupplierProduct:id}/link-group-sko', LinkOrgSupplierProductToGroupSko::class)->name('org_supplier_product.link_group_sko')->withoutScopedBindings();
    Route::post('packing-spec/{packingSpec:id}/return', ReturnPackingSpec::class)->name('packing_spec.return')->withoutScopedBindings();
    Route::post('packing-spec/{packingSpec:id}/verify', VerifyPackingSpec::class)->name('packing_spec.verify')->withoutScopedBindings();
    Route::get('packing-spec/{packingSpec:id}/pdf', PdfPackingSpec::class)->name('packing_spec.pdf')->withoutScopedBindings();

    Route::post('shop', StoreShop::class)->name('shop.store');
    Route::post('shop-external/{engine}', StoreExternalShop::class)->name('shop.external.store');
    Route::patch('shop/{shop:id}', UpdateShop::class)->name('shop.update')->withoutScopedBindings();
    Route::post('shop/{shop:id}/catalogue-text-versions/check', CheckCatalogueTextVersions::class)->name('shop.catalogue_text_versions.check')->withoutScopedBindings();
    Route::patch('shop/{shop:id}/shopify-connect', ConnectShopifyExternalShop::class)->name('shop.shopify.connect')->withoutScopedBindings();
    Route::patch('shop/{shop:id}/sales-target', UpdateShopSalesTarget::class)->name('shop.sales_target.update')->withoutScopedBindings();
    Route::patch('shop/{shop:id}/google-ads/campaign/{trafficSourceCampaign:id}', UpdateGoogleAdsCampaign::class)
        ->name('shop.google_ads.campaign.update')->withoutScopedBindings();
    Route::patch('shop/{shop:id}/google-ads/campaign/{trafficSourceCampaign:id}/element', UpdateGoogleAdsCampaignElement::class)
        ->name('shop.google_ads.campaign.element.update')->withoutScopedBindings();
    Route::post('shop/{shop:id}/google-ads/campaign', StoreGoogleAdsCampaign::class)
        ->name('shop.google_ads.campaign.store');
    Route::post('shop/{shop:id}/google-ads/image', App\Actions\CRM\TrafficSourceCampaign\GoogleAds\StoreGoogleAdsImage::class)
        ->name('shop.google_ads.image.store');
    Route::post('shop/{shop:id}/google-ads/campaign/{trafficSourceCampaign:id}/publish', App\Actions\CRM\TrafficSourceCampaign\GoogleAds\PublishGoogleAdsCampaign::class)
        ->name('shop.google_ads.campaign.publish')->withoutScopedBindings();
    Route::patch('shop/{shop:id}/google-ads/campaign/{trafficSourceCampaign:id}/in-process', App\Actions\CRM\TrafficSourceCampaign\GoogleAds\UpdateInProcessGoogleAdsCampaign::class)
        ->name('shop.google_ads.campaign.in_process.update')->withoutScopedBindings();
    Route::post('shop/{shop:id}/google-ads/campaign/{trafficSourceCampaign:id}/pause', App\Actions\CRM\TrafficSourceCampaign\GoogleAds\PauseGoogleAdsCampaign::class)
        ->name('shop.google_ads.campaign.pause')->withoutScopedBindings();
    Route::post('shop/{shop:id}/google-ads/campaign/{trafficSourceCampaign:id}/resume', App\Actions\CRM\TrafficSourceCampaign\GoogleAds\ResumeGoogleAdsCampaign::class)
        ->name('shop.google_ads.campaign.resume')->withoutScopedBindings();
    Route::post('shop/{shop:id}/google-ads/campaign/{trafficSourceCampaign:id}/keyword', StoreGoogleAdsKeyword::class)
        ->name('shop.google_ads.campaign.keyword.store')->withoutScopedBindings();
    Route::post('shop/{shop:id}/google-ads/campaign/{trafficSourceCampaign:id}/ad', StoreGoogleAdsAd::class)
        ->name('shop.google_ads.campaign.ad.store')->withoutScopedBindings();
    Route::patch('shop/{shop:id}/google-ads/campaign/{trafficSourceCampaign:id}/negative-keywords', UpdateGoogleAdsNegativeKeywords::class)
        ->name('shop.google_ads.campaign.negative_keywords.update')->withoutScopedBindings();
    Route::post('fulfilment', StoreFulfilmentFromUI::class)->name('fulfilment.store');

    Route::prefix('boxes')->name('boxes.')->group(function () {
        Route::post('/', StoreBox::class)->name('store');
        Route::patch('{box:id}', UpdateBox::class)->name('update')->withoutScopedBindings();
        Route::delete('{box:id}', DeleteBox::class)->name('delete')->withoutScopedBindings();
    });

    Route::prefix('fulfilment/{fulfilment:id}/rentals')->name('fulfilment.rentals.')->group(function () {
        Route::post('/', StoreRental::class)->name('store');
        Route::patch('{rental:id}', [UpdateRental::class, 'inFulfilment'])->name('update')->withoutScopedBindings();
    });

    Route::prefix('fulfilment/{fulfilment:id}/services')->name('fulfilment.services.')->group(function () {
        Route::post('/', [StoreService::class, 'inFulfilment'])->name('store');
    });

    Route::prefix('fulfilment/{fulfilment:id}/goods')->name('fulfilment.goods.')->group(function () {
        Route::post('/', [StoreProduct::class, 'inFulfilment'])->name('store');
    });

    Route::prefix('/shop/{shop:id}/catalogue/collections')->name('catalogue.collections.')->group(function () {
        Route::post('/', StoreCollection::class)->name('store');
        Route::patch('{collection:id}', UpdateCollection::class)->name('update')->withoutScopedBindings();
    });

    Route::prefix('/shop/{shop:id}/catalogue/departments')->name('catalogue.departments.')->group(function () {
        Route::post('/', StoreProductCategory::class)->name('store')->withoutScopedBindings();
        Route::post('family/store/{productCategory:id}', [StoreProductCategory::class, 'inDepartment'])->name('family.store')->withoutScopedBindings();
        Route::post('sub-department/store/{productCategory:id}', [StoreProductCategory::class, 'inDepartment'])->name('sub-department.store')->withoutScopedBindings();
    });

    Route::prefix('/shop/{shop:id}/catalogue/families')->name('catalogue.families.')->group(function () {
        Route::post('{family:id}/product/store', [StoreProduct::class, 'inFamily'])->name('product.store')->withoutScopedBindings();
    });

    Route::post('/shop/{shop:id}/customer', StoreCustomer::class)->name('shop.customer.store');

    Route::post('/shop/{shop:id}/product/', [StoreProduct::class, 'inShop'])->name('show.product.store');

    Route::post('product/{product:id}/images/attach', AttachImagesToProduct::class)->name('product.images.attach')->withoutScopedBindings();
    Route::delete('product/{product:id}/images/{media:id}/media', DeleteImagesFromProduct::class)->name('product.images.delete')->withoutScopedBindings();

    Route::patch('/payment-account/{paymentAccount:id}', UpdatePaymentAccount::class)->name('payment-account.update')->withoutScopedBindings();
    Route::post('/payment-account', StorePaymentAccount::class)->name('payment-account.store');
    Route::post('/payment-service-provider/{paymentServiceProvider:id}', StoreOrgPaymentServiceProvider::class)->name('payment-service-provider.store')->withoutScopedBindings();

    Route::post('/payment-service-provider/{paymentServiceProvider:id}/account', StoreOrgPaymentServiceProviderAccount::class)->name('payment-service-provider-account.store')->withoutScopedBindings();


    Route::patch('/payment/{payment:id}/cancel', CancelPayment::class)->name('payment.cancel')->withoutScopedBindings();

    Route::post('/bank-payee', App\Actions\Accounting\BankPayee\SetBankPayeeCategory::class)->name('bank_payee.set');
    Route::post('/bank-transaction/{bankTransaction:id}/pay-order', PayBankTransactionToOrder::class)->name('bank_transaction.pay_order')->withoutScopedBindings();
    Route::post('/bank-transaction/{bankTransaction:id}/customer-credit', PayBankTransactionToCustomerCredit::class)->name('bank_transaction.customer_credit')->withoutScopedBindings();
    Route::post('/bank-transaction/{bankTransaction:id}/dismiss', DismissBankTransaction::class)->name('bank_transaction.dismiss')->withoutScopedBindings();
    Route::post('/bank-transaction/{bankTransaction:id}/restore', RestoreBankTransaction::class)->name('bank_transaction.restore')->withoutScopedBindings();
    Route::post('/shop/{shop:id}/bank-transaction/{bankTransaction:id}/pay-order', [PayBankTransactionToOrder::class, 'inShop'])->name('shop.bank_transaction.pay_order')->withoutScopedBindings();
    Route::post('/received-e-invoice/{receivedEInvoice:id}/match', App\Actions\Accounting\EInvoice\MatchReceivedEInvoice::class)->name('received_e_invoice.match')->withoutScopedBindings();
    Route::post('/received-e-invoice/{receivedEInvoice:id}/vendor', App\Actions\Accounting\EInvoice\SetReceivedEInvoiceVendor::class)->name('received_e_invoice.vendor')->withoutScopedBindings();
    Route::post('/shop/{shop:id}/bank-transaction/{bankTransaction:id}/customer-credit', [PayBankTransactionToCustomerCredit::class, 'inShop'])->name('shop.bank_transaction.customer_credit')->withoutScopedBindings();
    Route::post('/shop/{shop:id}/bank-transaction/{bankTransaction:id}/our-customer', [\App\Actions\Accounting\BankTransaction\PointBankTransactionToCustomer::class, 'inShop'])->name('shop.bank_transaction.point_customer')->withoutScopedBindings();
});

Route::name('fulfilment-transaction.')->prefix('fulfilment_transaction/{fulfilmentTransaction:id}')->group(function () {
    Route::patch('', UpdateFulfilmentTransaction::class)->name('update');
    Route::delete('', DeleteFulfilmentTransaction::class)->name('delete');
});

Route::name('recurring-bill.')->prefix('recurring-bill/{recurringBill:id}')->group(function () {
    Route::patch('', UpdateRecurringBilling::class)->name('update');
    Route::patch('consolidate', ConsolidateRecurringBill::class)->name('consolidate');
    Route::post('transaction/{historicAsset:id}', StoreRecurringBillTransaction::class)->name('transaction.store')->withoutScopedBindings();
});

Route::patch('recurring-bill-transaction/{recurringBillTransaction:id}', UpdateRecurringBillTransaction::class)->name('recurring_bill_transaction.update');
Route::delete('recurring-bill-transaction/{recurringBillTransaction:id}', DeleteRecurringBillTransaction::class)->name('recurring_bill_transaction.delete');

Route::name('product.')->prefix('product')->group(function () {
    Route::post('/product/', StoreProduct::class)->name('store');
    Route::patch('/{product:id}/offline', SetProductOffline::class)->name('offline');
    Route::patch('/{product:id}/retire-into-replacement', RetireProductIntoReplacement::class)->name('retire_into_replacement');
    Route::patch('/{product:id}/keep-as-separate', KeepRetiredProductAsSeparate::class)->name('keep_as_separate');
    Route::patch('/{product:id}/update', UpdateProduct::class)->name('update');
    Route::post('/{product:id}/translation-review', [RecordTranslationReview::class, 'inProduct'])->name('translation_review.store');
    Route::get('/{product:id}/text-versions', [GetCatalogueTextVersions::class, 'inProduct'])->name('text_versions.index');
    Route::post('/{product:id}/text-versions/{version}/restore', [RestoreCatalogueTextVersion::class, 'inProduct'])->name('text_versions.restore')->withoutScopedBindings();
    Route::post('/{product:id}/translate-from-master', [TranslateFromMaster::class, 'inProduct'])->name('translate_from_master');
    Route::patch('/{product:id}/exclusive-customers', SyncProductExclusiveCustomers::class)->name('exclusive_customers.update');
    Route::patch('/{shop:id}/bulk-update', UpdateBulkProduct::class)->name('bulk_update');
    Route::patch('/{shop:id}/bulk-set-active', SetBulkProductsActive::class)->name('bulk_set_active');
    Route::delete('/{product:id}/delete', DeleteProduct::class)->name('delete');
    Route::patch('/{product:id}/move-family', MoveFamilyProductToOtherFamily::class)->name('move_family');
    Route::post('/{product:id}/content', [StoreModelHasContent::class, 'inProduct'])->name('content.store');
    Route::post('{product:id}/images', UploadImagesToProduct::class)->name('images.store')->withoutScopedBindings();
    Route::patch('{product:id}/update_images', UpdateProductImages::class)->name('images.update_images')->withoutScopedBindings();
    Route::patch('{product:id}/media/{media:id}/alt', UpdateProductImageAlt::class)->name('images.update_image_alt')->withoutScopedBindings();
    Route::delete('{product:id}/media/{media:id}/delete', DeleteImagesFromProduct::class)->name('images.delete_images')->withoutScopedBindings();

    Route::name('external.')->prefix('external')->group(function () {
        Route::patch('/{product:id}/update', UpdateTradeUnitsForExternalProduct::class)->name('update');
    });
});

Route::name('pallet-delivery.')->prefix('pallet-delivery/{palletDelivery:id}')->group(function () {
    Route::patch('/', UpdatePalletDelivery::class)->name('update');
    Route::post('submit-and-confirm', SubmitAndConfirmPalletDelivery::class)->name('submit_and_confirm');
    Route::post('cancel', CancelPalletDelivery::class)->name('cancel');

    Route::post('confirm', ConfirmPalletDelivery::class)->name('confirm');
    Route::post('received', ReceivePalletDelivery::class)->name('received');
    Route::post('booking', StartBookingPalletDelivery::class)->name('booking');
    Route::post('booked-in', SetPalletDeliveryAsBookedIn::class)->name('booked-in');
    Route::delete('booked-in-delete', DeleteBookedInPalletDelivery::class)->name('booked-in-delete');

    Route::post('attachment/attach', [AttachAttachmentToModel::class, 'inPalletDelivery'])->name('attachment.attach');
    Route::delete('attachment/{attachment:id}/detach', [DetachAttachmentFromModel::class, 'inPalletDelivery'])->name('attachment.detach')->withoutScopedBindings();

    Route::post('pallet-upload', ImportPalletsInPalletDelivery::class)->name('pallet.upload');
    Route::post('pallet-upload-with-stored-items', ImportPalletsInPalletDeliveryWithStoredItems::class)->name('pallet.upload.with-stored-items');
    Route::post('pallet', StorePalletCreatedInPalletDelivery::class)->name('pallet.store');
    Route::post('multiple-pallet', StoreMultiplePalletsFromDelivery::class)->name('multiple-pallets.store');

    Route::post('transaction', [StoreFulfilmentTransaction::class, 'inPalletDelivery'])->name('transaction.store');
    Route::post('transactions', [BulkStoreFulfilmentTransactions::class, 'inPalletDelivery'])->name('transaction.bulk_store');
    Route::patch('delete', DeletePalletDelivery::class)->name('delete');

    Route::get('pdf', PdfPalletDelivery::class)->name('pdf');
});

Route::name('pallet-return.')->prefix('pallet-return/{palletReturn:id}')->group(function () {
    Route::post('pick-all-with-stored-items', PickedPalletReturnWithStoredItems::class)->name('pick_all_with_stored_items');
    Route::post('address', AddAddressToPalletReturn::class)->name('address.store');
    Route::patch('address/switch', SwitchPalletReturnDeliveryAddress::class)->name('address.switch');
    Route::patch('address/update', UpdatePalletReturnDeliveryAddress::class)->name('address.update');
    Route::delete('address/delete', DeletePalletReturnAddress::class)->name('address.delete');

    Route::post('dispatch', DispatchPalletReturn::class)->name('dispatch');
    Route::patch('delete', DeletePalletReturn::class)->name('delete');
    Route::patch('cancel', CancelPalletReturn::class)->name('cancel');
    Route::delete('dispatched-delete', DeleteDispatchedPalletReturn::class)->name('dispatched-delete');

    Route::post('attachment/attach', [AttachAttachmentToModel::class, 'inPalletReturn'])->name('attachment.attach');
    Route::delete('attachment/{attachment:id}/detach', [DetachAttachmentFromModel::class, 'inPalletReturn'])->name('attachment.detach')->withoutScopedBindings();
    Route::post('print-all', PrintPalletReturnDocuments::class)->name('print.all');

    Route::post('transaction', [StoreFulfilmentTransaction::class, 'inPalletReturn'])->name('transaction.store');
    Route::post('transactions', [BulkStoreFulfilmentTransactions::class, 'inPalletReturn'])->name('transaction.bulk_store');
    Route::post('pallet', AttachPalletsToReturn::class)->name('pallet.store');
    Route::post('attach-pallet/{pallet:id}', AttachPalletToReturn::class)->name('pallet.attach')->withoutScopedBindings();
    Route::delete('detach-pallet/{pallet:id}', DetachPalletFromReturn::class)->name('pallet.detach');
    Route::post('pallet-stored-item/{palletStoredItem:id}', AttachStoredItemToReturn::class)->name('stored_item.store')->withoutScopedBindings();
    Route::post('pallet-stored-item/pick/{palletStoredItem:id}', PickNewPalletReturnItem::class)->name('pallet_return_item.new_pick')->withoutScopedBindings();
    Route::post('pallet-return-item-upload', [ImportPalletReturnItem::class, 'fromGrp'])->name('pallet-return-item.upload');

    Route::post('revert-to-in-process', RevertPalletReturnToInProcess::class)->name('revert-to-in-process');
    Route::post('revert-to-picking', RevertPalletReturnToPicking::class)->name('revert-to-picking');
    Route::post('pallet-upload', ImportPalletsInPalletDelivery::class)->name('pallet.upload');
    Route::patch('/', UpdatePalletReturn::class)->name('update');
    Route::get('stored-item-picking-pdf', PdfPickingStoredItemReturn::class)->name('stored_item_picking.pdf');
    Route::get('pallet-picking-pdf', PdfPickingPalletReturn::class)->name('pallet_picking.pdf');
    Route::get('pdf', PdfPalletReturn::class)->name('pdf');
    Route::get('print-documents-pdf', PdfPalletReturnParcelDocuments::class)->name('print.documents');
    Route::get('print-shipping-label-pdf', PdfPalletReturnShippingLabel::class)->name('print.shipping_label');

    Route::post('/shipment-from-fulfilment', CreateShipmentInPalletReturnInFulfilment::class)->name('shipment_from_fulfilment.store');
    Route::post('/shipment-from-warehouse', CreateShipmentInPalletReturnInWarehouse::class)->name('shipment_from_warehouse.store');
    Route::post('/shipment-from-tiktok', [ProcessTiktokOrderShipment::class, 'inFulfilment'])->name('shipment_from_tiktok.store');

    Route::delete('/detach-shipment/{shipment}', DetachShipmentFromPalletReturn::class)->name('shipment.detach');
});

Route::name('pallet.')->prefix('pallet/{pallet:id}')->group(function () {
    Route::delete('', DeletePallet::class)->name('delete');
    Route::patch('', UpdatePallet::class)->name('update');
    Route::patch('rental', SetPalletRental::class)->name('rental.update');

    Route::patch('pallet-return-item', SyncPalletReturnItem::class)->name('pallet-return-item.sync');

    Route::delete('stored/delete', DeleteStoredPallet::class)->name('stored.delete');
    Route::post('stored-items', SyncStoredItemToPallet::class)->name('stored-items.update');
    Route::post('stored-items/audit/{storedItemAudit:id}', SyncStoredItemToPalletAudit::class)->name('stored-items.audit')->withoutScopedBindings();
    Route::delete('stored-items/reset', ResetAuditStoredItemToPallet::class)->name('stored-items.audit.reset');
    Route::patch('book-in', BookInPallet::class)->name('book_in');
    Route::patch('not-received', SetPalletAsNotReceived::class)->name('not-received');
    Route::patch('undo-not-received', UndoNotReceivedPallet::class)->name('undo-not-received');
    Route::patch('undo-booked-in', UndoBookedInPallet::class)->name('undo_book_in');


    Route::patch('return', ReturnPallet::class)->name('return');
    Route::patch('damaged', SetPalletAsDamaged::class)->name('damaged');
    Route::patch('lost', SetPalletAsLost::class)->name('lost');
    Route::patch('back-to-storing', SetPalletBackToStoring::class)->name('pallet.back-to-storing');
    Route::patch('location', UpdatePalletLocation::class)->name('location.update');
});

Route::name('pallet-return-item.')->prefix('pallet-return-item/{palletReturnItem}')->group(function () {
    Route::patch('', PickWholePalletInPalletReturn::class)->name('set_as_picked');
    Route::patch('pick', PickPalletReturnItemInPalletReturnWithStoredItem::class)->name('pick');
    Route::patch('undo-picking-stored-item', UndoStoredItemPick::class)->name('undo-picking-stored-item');
    Route::patch('not-picked', NotPickedPalletFromReturn::class)->name('not-picked');
    Route::patch('not-picked-pallet', SetNotPickedPallet::class)->name('not-picked-pallet');
    Route::patch('undo-picking', UndoPickingPalletFromReturn::class)->name('undo-picking');
    Route::patch('undo', UndoPalletReturnItem::class)->name('undo-confirmed');
});

Route::post('{customerSalesChannel:id}/shopify-batch-upload', CreateNewBulkPortfoliosToShopify::class)->name('shopify.batch_upload')->withoutScopedBindings();
Route::post('{customerSalesChannel:id}/shopify-batch-match', MatchBulkPortfoliosToCurrentShopifyProduct::class)->name('shopify.batch_match')->withoutScopedBindings();
Route::post('{customerSalesChannel:id}/shopify-batch-all', CreateNewBulkPortfoliosToShopify::class)->name('shopify.batch_all')->withoutScopedBindings();

Route::post('{customerSalesChannel:id}/woo-batch-upload', StoreBulkNewProductToCurrentWooCommerce::class)->name('woo.batch_upload')->withoutScopedBindings();
Route::post('{customerSalesChannel:id}/woo-batch-match', MatchBulkNewProductToCurrentWooCommerce::class)->name('woo.batch_match')->withoutScopedBindings();
Route::post('{customerSalesChannel:id}/woo-batch-all', StoreBulkNewProductToCurrentWooCommerce::class)->name('woo.batch_all')->withoutScopedBindings();
Route::post('{customerSalesChannel:id}/revive', ReviveInActiveWooChannel::class)->name('woo.revive')->withoutScopedBindings();

Route::post('{customerSalesChannel:id}/ebay-batch-upload', StoreBulkNewProductToCurrentEbay::class)->name('ebay.batch_upload')->withoutScopedBindings();
Route::post('{customerSalesChannel:id}/ebay-batch-match', MatchBulkNewProductToCurrentEbay::class)->name('ebay.batch_match')->withoutScopedBindings();
Route::post('{customerSalesChannel:id}/ebay-batch-all', StoreBulkNewProductToCurrentEbay::class)->name('ebay.batch_all')->withoutScopedBindings();

Route::post('{customerSalesChannel:id}/batch-match', MatchBulkPortfoliosToPlatform::class)->name('platform.batch_match')->withoutScopedBindings();

Route::post('portfolio/{portfolio:id}/match-to-existing-shopify-product', MatchPortfolioToCurrentShopifyProduct::class)->name('portfolio.match_to_existing_shopify_product');
Route::post('portfolio/{portfolio:id}/store-new-shopify-product', StoreNewProductToCurrentShopify::class)->name('portfolio.store_new_shopify_product');

Route::post('portfolio/{portfolio:id}/match-to-existing-woo-product', MatchPortfolioToCurrentWooProduct::class)->name('portfolio.match_to_existing_woo_product');
Route::post('portfolio/{portfolio:id}/store-new-woo-product', StoreNewProductToCurrentWooCommerce::class)->name('portfolio.store_new_woo_product');

Route::post('portfolio/{portfolio:id}/match-to-existing-ebay-product', MatchPortfolioToCurrentEbayProduct::class)->name('portfolio.match_to_existing_ebay_product');
Route::post('portfolio/{portfolio:id}/store-new-ebay-product', StoreNewProductToCurrentEbay::class)->name('portfolio.store_new_ebay_product');

Route::post('portfolio/{portfolio:id}/match-to-existing-tiktok-product', MatchPortfolioToCurrentTiktokProduct::class)->name('portfolio.match_to_existing_tiktok_product');
Route::post('portfolio/{portfolio:id}/store-new-tiktok-product', StoreNewProductToCurrentTiktok::class)->name('portfolio.store_new_tiktok_product');

Route::post('portfolio/{portfolio:id}/match-to-existing-allegro-product', MatchPortfolioToCurrentAllegroProduct::class)->name('portfolio.match_to_existing_allegro_product');
Route::post('portfolio/{portfolio:id}/store-new-allegro-product', StoreNewProductToCurrentAllegro::class)->name('portfolio.store_new_allegro_product');
Route::post('portfolio/{portfolio:id}/match-to-existing-wix-product', MatchPortfolioToCurrentWixProduct::class)->name('portfolio.match_to_existing_wix_product');
Route::post('portfolio/{portfolio:id}/store-new-wix-product', StoreNewProductToCurrentWix::class)->name('portfolio.store_new_wix_product');

Route::patch('{storedItem:id}/stored-items/pallets', SyncStoredItemPallet::class)->name('stored-items.pallets.update');
Route::patch('{storedItem:id}/stored-items', MoveStoredItem::class)->name('stored-items.move');
Route::delete('{storedItem:id}/stored-items', DeleteStoredItem::class)->name('stored-items.delete');

Route::name('printing.')->prefix('printing/{shipment:id}')->group(function () {
    Route::post('', PrintShipmentLabel::class)->name('shipment.label');
});

Route::name('print_station.')->prefix('print-station')->middleware(EnsurePrintStationsAreAvailable::class)->group(function () {
    Route::post('', StorePrintStation::class)->name('store');
    Route::patch('printers/{printStationPrinter:id}', UpdatePrintStationPrinter::class)->name('printer.update');
    Route::post('printers/{printStationPrinter:id}/test', PrintTestLabel::class)->name('printer.test');
    Route::patch('{printStation:id}', UpdatePrintStation::class)->name('update');
    Route::post('{printStation:id}/code', RenewPrintStationCode::class)->name('code');
});

Route::prefix('rental-agreement/{rentalAgreement:id}')->group(function () {
    Route::patch('', UpdateRentalAgreement::class)->name('rental-agreement.update');
    Route::patch('publish-prices', PublishRentalAgreementPrices::class)->name('rental-agreement.publish-prices');
});

Route::post('static-website-snapshot/{snapshot:id}/restore', App\Actions\Web\StaticWebsite\RestoreStaticWebsiteSnapshot::class)->name('static_website_snapshot.restore');
Route::patch('static-website/{staticWebsite:id}', App\Actions\Web\StaticWebsite\UpdateStaticWebsite::class)->name('static_website.update')->withoutScopedBindings();
Route::post('static-website/{staticWebsite:id}/break-cache', App\Actions\Web\StaticWebsite\BreakStaticWebsiteCache::class)->name('static_website.break_cache')->withoutScopedBindings();
Route::post('static-webpage/{webpage:id}/break-cache', [App\Actions\Web\StaticWebsite\BreakStaticWebsiteCache::class, 'inWebpage'])->name('static_webpage.break_cache')->withoutScopedBindings();

Route::name('banner.')->prefix('banner/{banner:id}')->group(function () {
    Route::patch('publish', PublishBanner::class)->name('publish');
    Route::patch('layout', UpdateUnpublishedBannerSnapshot::class)->name('layout.update');
    Route::post('images', UploadImagesToBanner::class)->name('images.store');
    Route::post('set-snapshot-to-banner/{snapshot:id}', SetSnapshotToBanner::class)->name('snapshot_to_banner.store')->withoutScopedBindings();
});

Route::name('shop.')->prefix('shop/{shop:id}')->group(function () {
    Route::post('email-chat', [StartCustomerEmailChat::class, 'inShop'])->name('email_chat.store');
    Route::patch('customer-email-template/{customerEmailTemplate:id}', UpdateCustomerEmailTemplate::class)->name('customer_email_template.update');
    Route::patch('customers/shop-type', UpdateCustomersShopType::class)->name('customers.shop_type.update');
    Route::post('prospect/upload', [ImportShopProspects::class, 'inShop'])->name('prospects.upload');
    Route::post('social-media/upload', ImportSocialMediaInsights::class)->name('social_media.upload');
    Route::post('social-media/sync', SyncShopFromMeta::class)->name('social_media.sync');
    Route::post('prospect/mailshot', StoreProspectMailshot::class)->name('prospect.mailshot.store');
    Route::post('prospect/mailshot/{mailshot:id}/send', SendProspectMailShot::class)->name('prospect.mailshot.send')->withoutScopedBindings();
    Route::post('prospect', StoreProspect::class)->name('prospect.store');
    Route::post('appointment', StoreAppointment::class)->name('appointment.store');
    Route::post('appointment-type', StoreAppointmentType::class)->name('appointment_type.store');
    Route::post('appointment-block', StoreAppointmentBlock::class)->name('appointment_block.store');
    Route::delete('appointment-block/{appointmentBlock:id}', DeleteAppointmentBlock::class)->name('appointment_block.delete');
    Route::post('appointment-staff', StoreAppointmentStaff::class)->name('appointment_staff.store');
    Route::patch('appointment-staff/{user:id}', UpdateAppointmentStaff::class)->name('appointment_staff.update')->withoutScopedBindings();
    Route::delete('appointment-staff/{user:id}', DeleteAppointmentStaff::class)->name('appointment_staff.delete')->withoutScopedBindings();
    Route::post('website', StoreWebsite::class)->name('website.store');

    Route::name('sender_email.')->prefix('sender-email')->group(function () {
        Route::post('verify', [SendIdentityEmailVerification::class, 'inShop'])->name('verify');
    });

    Route::post('website/{website:id}/webpage', [StoreWebpage::class, 'inShop'])->name('webpage.store')->withoutScopedBindings();
    Route::post('website/{website:id}/blog-webpage', [StoreWebpage::class, 'inBlog'])->name('blog_webpage.store')->withoutScopedBindings();

    Route::prefix('website/{website:id}/banner')->name('website.banner.')->group(function () {
        Route::prefix('{banner:id}')->group(function () {
            Route::patch('', UpdateBanner::class)->name('update')->withoutScopedBindings();

            Route::delete('', DeleteBanner::class)->name('delete')->withoutScopedBindings();
            Route::patch('shutdown', ShutdownBanner::class)->name('shutdown')->withoutScopedBindings();
            Route::patch('switch-on', PublishBanner::class)->name('switch-on')->withoutScopedBindings();
        });
    });

    Route::prefix('website/{website:id}')->name('website.')->group(function () {
        Route::prefix('announcements')->name('announcement.')->group(function () {
            Route::post('{announcement}/upload-images', UploadImagesToAnnouncement::class)->name('upload-images.store')->withoutScopedBindings();
            Route::post('/', StoreAnnouncement::class)->name('store')->withoutScopedBindings();
            Route::patch('{announcement}/publish', PublishAnnouncement::class)->name('publish')->withoutScopedBindings();
            Route::patch('{announcement}', UpdateAnnouncement::class)->name('update')->withoutScopedBindings();
            Route::delete('{announcement}/reset', ResetAnnouncement::class)->name('reset')->withoutScopedBindings();
            Route::patch('{announcement}/toggle', ToggleAnnouncement::class)->name('toggle')->withoutScopedBindings();
            Route::delete('{announcement}', DeleteAnnouncement::class)->name('delete')->withoutScopedBindings();
        });

        Route::prefix('homepage-lines')->name('featured_line.')->group(function () {
            Route::post('override', StoreWebsiteFeaturedLineOverride::class)->name('override')->withoutScopedBindings();
            Route::post('confirm', ConfirmWebsiteHomepageBanners::class)->name('confirm')->withoutScopedBindings();
            Route::delete('{websiteFeaturedLine:id}', DeleteWebsiteFeaturedLineOverride::class)->name('delete')->withoutScopedBindings();
        });

        Route::prefix('ab-tests')->name('ab_test.')->group(function () {
            Route::post('/', StoreWebpageAbTest::class)->name('store')->withoutScopedBindings();
            Route::patch('{webpageAbTest:id}/start', StartWebpageAbTest::class)->name('start')->withoutScopedBindings();
            Route::patch('{webpageAbTest:id}/stop', StopWebpageAbTest::class)->name('stop')->withoutScopedBindings();
        });

        Route::prefix('dialogs')->name('website_dialog.')->group(function () {
            Route::post('/', StoreWebsiteDialog::class)->name('store')->withoutScopedBindings();
            Route::post('{websiteDialog:id}/upload-images', UploadImagesToWebsiteDialog::class)->name('upload-images.store')->withoutScopedBindings();
            Route::patch('{websiteDialog:id}/publish', PublishWebsiteDialog::class)->name('publish')->withoutScopedBindings();
            Route::patch('{websiteDialog:id}/reset', ResetWebsiteDialog::class)->name('reset')->withoutScopedBindings();
            Route::patch('{websiteDialog:id}/toggle', ToggleWebsiteDialog::class)->name('toggle')->withoutScopedBindings();
            Route::patch('{websiteDialog:id}', UpdateWebsiteDialog::class)->name('update')->withoutScopedBindings();
            Route::delete('{websiteDialog:id}', DeleteWebsiteDialog::class)->name('delete')->withoutScopedBindings();
        });
    });

    Route::name('outboxes.')->prefix('outboxes/{outbox:id}')->group(function () {
        Route::post('publish', PublishOutbox::class)->name('publish')->withoutScopedBindings();
        Route::patch('update', [UpdateOutbox::class, 'inShop'])->name('update')->withoutScopedBindings();
        Route::patch('workshop', UpdateWorkshopOutbox::class)->name('workshop.update')->withoutScopedBindings();
        Route::post('send/test', [SendTestEmail::class, 'asControllerOutbox'])->name('send.test')->withoutScopedBindings();
        Route::post('workshop/template', StoreWorkshopOutboxTemplate::class)->name('workshop.store.template')->withoutScopedBindings();
        Route::post('newsletter/{mailshot:id}/send', SendMailShot::class)->name('newsletter.send')->withoutScopedBindings();
        Route::post('newsletter/{mailshot:id}/schedule', SetMailshotAsScheduled::class)->name('newsletter.schedule')->withoutScopedBindings();
        Route::post('newsletter/{mailshot:id}/cancel-schedule', CancelMailshotSchedule::class)->name('newsletter.cancel-schedule')->withoutScopedBindings();

        Route::post('mailshot/{mailshot:id}/send', SendMailShot::class)->name('mailshot.send')->withoutScopedBindings();
        Route::post('mailshot/{mailshot:id}/schedule', SetMailshotAsScheduled::class)->name('mailshot.schedule')->withoutScopedBindings();
        Route::post('mailshot/{mailshot:id}/cancel-schedule', CancelMailshotSchedule::class)->name('mailshot.cancel-schedule')->withoutScopedBindings();
    });

    Route::patch('whatsapp-outboxes/{whatsappOutbox:id}', [UpdateWhatsappOutbox::class, 'inShop'])->name('whatsapp_outboxes.update')->withoutScopedBindings();

    Route::name('mailshot.')->prefix('mailshot/{mailshot:id}')->group(function () {
        Route::patch('/workshop', UpdateWorkshopMailShot::class)->name('workshop.update')->withoutScopedBindings();
        Route::post('publish', PublishMailshot::class)->name('publish')->withoutScopedBindings();
        Route::delete('', DeleteMailshot::class)->name('delete')->withoutScopedBindings();
        Route::post('as-new-template', [StoreMailshotAsNewTemplate::class, 'inMailshot'])->name('store.as-new-template')->withoutScopedBindings();
        Route::patch('recipient-filter', UpdateMailshotRecipientFilter::class)->name('recipient-filter.update')->withoutScopedBindings();
        Route::post('stop-mailshot', StopMailshot::class)->name('stop')->withoutScopedBindings();
        Route::post('resume-mailshot', ResumeMailshot::class)->name('resume')->withoutScopedBindings();
        Route::get('convert-to-blog', ConvertMailshotToBlog::class)->name('convert-to-blog')->withoutScopedBindings();
        Route::post('second-wave', SetMailshotSecondWaveStatus::class)->name('second-wave')->withoutScopedBindings();
        Route::patch('second-wave', UpdateMailshotSecondWave::class)->name('second-wave.update')->withoutScopedBindings();
        Route::post('ab-test', SetMailshotAbTest::class)->name('ab-test')->withoutScopedBindings();
        Route::post('ab-test/winner', SendMailshotAbTestWinner::class)->name('ab-test.winner')->withoutScopedBindings();
        Route::post('send-test', SendTestEmail::class)->name('send-test');
    });


    Route::name('email-template.')->prefix('email-template')->group(function () {
        Route::post('', StoreMailshotTemplate::class)->name('store')->withoutScopedBindings();
        Route::post('common-outbox', [StoreMailshotTemplate::class, 'inCommonOutbox'])->name('store.common-outbox')->withoutScopedBindings();
        Route::patch('{emailTemplate:id}', UpdateMailshotTemplate::class)->name('update')->withoutScopedBindings();
        Route::post('{emailTemplate:id}/as-new-template', StoreMailshotAsNewTemplate::class)->name('store.as-new-template')->withoutScopedBindings();
        Route::delete('{emailTemplate:id}', DeleteMailshotTemplate::class)->name('delete')->withoutScopedBindings();
        Route::post('{emailTemplate:id}/send-test', [SendTestEmail::class, 'asControllerTemplate'])->name('send-test');
    });
});

Route::name('fulfilment.')->prefix('fulfilment/{fulfilment:id}')->group(function () {
    Route::post('website', [StoreWebsite::class, 'inFulfilment'])->name('website.store');
    Route::post('fulfilment-customer', StoreFulfilmentCustomer::class)->name('fulfilment_customer.store');
    Route::post('courier-invoices', UploadCourierInvoice::class)->name('courier_invoices.upload');
    Route::post('work-sessions', StoreFulfilmentWorkSessions::class)->name('work_sessions.store');
    Route::patch('website/{website:id}', [UpdateWebsite::class, 'inFulfilment'])->name('website.update')->withoutScopedBindings();

    Route::post('website/{website:id}/webpage', [StoreWebpage::class, 'inFulfilment'])->name('webpage.store')->withoutScopedBindings();

    Route::name('outboxes.')->prefix('outboxes/{outbox:id}')->group(function () {
        Route::patch('/', UpdateOutbox::class)->name('update')->withoutScopedBindings();
        Route::post('publish', PublishOutbox::class)->name('publish')->withoutScopedBindings();
        Route::patch('workshop', UpdateWorkshopOutbox::class)->name('workshop.update')->withoutScopedBindings();
        Route::post('send-test', [SendTestEmail::class, 'asControllerFulfillment'])->name('send.test')->withoutScopedBindings();
    });
});

Route::name('outboxes.')->prefix('outboxes/{outbox}')->group(function () {
    Route::post('subscriber', StoreManyOutboxHasSubscriber::class)->name('subscriber.store')->withoutScopedBindings();
    Route::delete('subscriber/{outBoxHasSubscriber:id}', DeleteOutboxHasSubscriber::class)->name('subscriber.delete')->withoutScopedBindings();
});

Route::patch('courier-invoice-line/{courierInvoiceLine:id}', UpdateCourierInvoiceLine::class)->name('courier_invoice_line.update');
Route::patch('fulfilment-work-session/{fulfilmentWorkSession:id}', UpdateFulfilmentWorkSession::class)->name('fulfilment_work_session.update');
Route::delete('fulfilment-work-session/{fulfilmentWorkSession:id}', DeleteFulfilmentWorkSession::class)->name('fulfilment_work_session.delete');
Route::post('fulfilment-work-session/{fulfilmentWorkSession:id}/charge', ChargeFulfilmentWorkSession::class)->name('fulfilment_work_session.charge');
Route::delete('fulfilment-work-session/{fulfilmentWorkSession:id}/charge', UnchargeFulfilmentWorkSession::class)->name('fulfilment_work_session.uncharge');
Route::post('fulfilment-customer-note/{fulfilmentCustomer}', StoreFulfilmentCustomerNote::class)->name('fulfilment_customer_note.store');
Route::patch('fulfilment-customer/{fulfilmentCustomer:id}', UpdateFulfilmentCustomer::class)->name('fulfilment_customer.update');
Route::patch('customer/{customer:id}/approve', ApproveCustomer::class)->name('customer.approve');
Route::patch('customer/{customer:id}/reject', RejectCustomer::class)->name('customer.reject');
Route::post('customer/{customer:id}/note', StoreCustomerNote::class)->name('customer.note.store');

Route::prefix('fulfilment-customer-space/{fulfilmentCustomer:id}')->as('fulfilment_customer_space.')->group(function () {
    Route::post('', StoreSpace::class)->name('store');
    Route::patch('spaces/{space:id}', UpdateSpace::class)->name('update')->withoutScopedBindings();
    Route::post('spaces/{space:id}/stop-rental', StopSpaceRental::class)->name('stop_rental')->withoutScopedBindings();
});


Route::patch('website-not-found-path/{websiteNotFoundPath:id}/ignored', UpdateWebsiteNotFoundPathIgnored::class)->name('website_not_found_path.ignored.update');
Route::patch('seo-tracked-keyword/{seoTrackedKeyword:id}', UpdateSeoTrackedKeyword::class)->name('seo_tracked_keyword.update');
Route::delete('seo-tracked-keyword/{seoTrackedKeyword:id}', DeleteSeoTrackedKeyword::class)->name('seo_tracked_keyword.delete');
Route::post('seo-tracked-keyword/{seoTrackedKeyword:id}/watch', ToggleSeoKeywordWatch::class)->name('seo_tracked_keyword.watch');
Route::patch('seo-competitor/{seoCompetitor:id}', UpdateSeoCompetitor::class)->name('seo_competitor.update');
Route::delete('seo-competitor/{seoCompetitor:id}', DeleteSeoCompetitor::class)->name('seo_competitor.delete');
Route::patch('seo-keyword-tag/{seoKeywordTag:id}', UpdateSeoKeywordTag::class)->name('seo_keyword_tag.update');
Route::delete('seo-keyword-tag/{seoKeywordTag:id}', DeleteSeoKeywordTag::class)->name('seo_keyword_tag.delete');
Route::post('seo-content-brief/{seoContentBrief:id}/retry', RetrySeoContentBrief::class)->name('seo_content_brief.retry');
Route::delete('seo-content-brief/{seoContentBrief:id}', DeleteSeoContentBrief::class)->name('seo_content_brief.delete');
Route::patch('seo-ai-prompt/{seoAiPrompt:id}', UpdateSeoAiPrompt::class)->name('seo_ai_prompt.update');
Route::delete('seo-ai-prompt/{seoAiPrompt:id}', DeleteSeoAiPrompt::class)->name('seo_ai_prompt.delete');
Route::post('webpage/{webpage:id}/seo-content-suggestions', RequestSeoContentSuggestions::class)->name('webpage.seo_content_suggestions.store')->withoutScopedBindings();
Route::patch('seo-content-suggestion/{seoContentSuggestion:id}/accept', AcceptSeoContentSuggestion::class)->name('seo_content_suggestion.accept');
Route::patch('seo-content-suggestion/{seoContentSuggestion:id}/dismiss', DismissSeoContentSuggestion::class)->name('seo_content_suggestion.dismiss');
Route::post('product-category/{productCategory:id}/seo-review', StoreFamilySeoReview::class)->name('product_category.seo_review.store')->withoutScopedBindings();
Route::patch('product-category/{productCategory:id}/seo-review/{seoContentSuggestion:id}/implement', ImplementFamilySeoSuggestion::class)->name('product_category.seo_review.implement')->withoutScopedBindings();
Route::patch('product-category/{productCategory:id}/seo-review/{seoContentSuggestion:id}/undo', UndoFamilySeoSuggestion::class)->name('product_category.seo_review.undo')->withoutScopedBindings();
Route::post('product-category/{productCategory:id}/seo-review/validate', ValidateFamilySeoReview::class)->name('product_category.seo_review.validate')->withoutScopedBindings();
Route::post('product/{product:id}/seo-review', StoreProductSeoReview::class)->name('product.seo_review.store')->withoutScopedBindings();
Route::patch('product/{product:id}/seo-review/{seoContentSuggestion:id}/implement', ImplementProductSeoSuggestion::class)->name('product.seo_review.implement')->withoutScopedBindings();
Route::patch('product/{product:id}/seo-review/{seoContentSuggestion:id}/undo', UndoProductSeoSuggestion::class)->name('product.seo_review.undo')->withoutScopedBindings();
Route::post('product/{product:id}/seo-review/validate', ValidateProductSeoReview::class)->name('product.seo_review.validate')->withoutScopedBindings();
Route::post('product/{product:id}/webpage-check', CheckProductWebpage::class)->name('product.webpage_check.store')->withoutScopedBindings();
Route::post('family/{family:id}/webpage-check', CheckFamilyWebpage::class)->name('family.webpage_check.store')->withoutScopedBindings();

Route::patch('crawl/{crawl:id}/stop', StopCrawlFromCrawler::class)->name('crawl.stop')->withoutScopedBindings();

Route::name('website.')->prefix('website/{website:id}')->group(function () {
    Route::patch('text-translation/{websiteTextTranslation:id}', App\Actions\Web\Website\UpdateWebsiteTextTranslation::class)->name('text_translation.update')->withoutScopedBindings();
    Route::post('crawl', StoreCrawl::class)->name('crawl.store');
    Route::post('crawl-schedule', SaveCrawlSchedule::class)->name('crawl_schedule.save');
    Route::delete('crawl-schedule', DeleteCrawlSchedule::class)->name('crawl_schedule.delete');
    Route::post('site-audit/issues/{issueType}/ask-to-fix', AskWebmastersToFixSiteAuditIssue::class)->name('site_audit.ask_to_fix');
    Route::post('publish/header', [PublishWebsiteMarginal::class, 'header'])->name('publish.header');
    Route::post('publish/footer', [PublishWebsiteMarginal::class, 'footer'])->name('publish.footer');

    Route::patch('autosave/header', [AutosaveWebsiteMarginal::class, 'header'])->name('autosave.header');
    Route::patch('autosave/footer', [AutosaveWebsiteMarginal::class, 'footer'])->name('autosave.footer');
    Route::patch('autosave/menu', [AutosaveWebsiteMarginal::class, 'menu'])->name('autosave.menu');
    Route::patch('autosave/sidebar', [AutosaveWebsiteMarginal::class, 'sidebar'])->name('autosave.sidebar');
    Route::patch('autosave/department', [AutosaveWebsiteMarginal::class, 'department'])->name('autosave.department');
    Route::patch('autosave/department_description', [AutosaveWebsiteMarginal::class, 'departmentDescription'])->name('autosave.department_description');
    Route::patch('autosave/sub_department', [AutosaveWebsiteMarginal::class, 'subDepartment'])->name('autosave.sub_department');
    Route::patch('autosave/family', [AutosaveWebsiteMarginal::class, 'family'])->name('autosave.family');
    Route::patch('autosave/families_overview', [AutosaveWebsiteMarginal::class, 'familiesOverview'])->name('autosave.families_overview');
    Route::patch('autosave/family_description', [AutosaveWebsiteMarginal::class, 'familiesDescription'])->name('autosave.family_description');
    Route::patch('autosave/product', [AutosaveWebsiteMarginal::class, 'product'])->name('autosave.product');
    Route::patch('autosave/products', [AutosaveWebsiteMarginal::class, 'products'])->name('autosave.products');
    Route::patch('autosave/collection', [AutosaveWebsiteMarginal::class, 'collection'])->name('autosave.collection');

    Route::post('publish/menu', [PublishWebsiteMarginal::class, 'menu'])->name('publish.menu');
    Route::post('publish/sidebar', [PublishWebsiteMarginal::class, 'sidebar'])->name('publish.sidebar');
    Route::post('publish/department', [PublishWebsiteMarginal::class, 'department'])->name('publish.department');
    Route::post('publish/department_description', [PublishWebsiteMarginal::class, 'department'])->name('publish.department_description');
    Route::post('publish/department_description', [PublishWebsiteMarginal::class, 'departmentDescription'])->name('publish.department_description');
    Route::post('publish/sub_department', [PublishWebsiteMarginal::class, 'subDepartment'])->name('publish.sub_department');
    Route::post('publish/family', [PublishWebsiteMarginal::class, 'family'])->name('publish.family');
    Route::post('publish/families_overview', [PublishWebsiteMarginal::class, 'familiesOverview'])->name('publish.families_overview');
    Route::post('publish/family_description', [PublishWebsiteMarginal::class, 'familyDescription'])->name('publish.family_description');
    Route::post('publish/product', [PublishWebsiteMarginal::class, 'product'])->name('publish.product');
    Route::post('publish/products', [PublishWebsiteMarginal::class, 'products'])->name('publish.products');
    Route::post('publish/collection', [PublishWebsiteMarginal::class, 'collection'])->name('publish.collection');

    Route::patch('/settings/update', PublishWebsiteProductTemplate::class)->name('settings.update');

    Route::patch('theme', [PublishWebsiteMarginal::class, 'theme'])->name('update.theme');

    Route::patch('', UpdateWebsite::class)->name('update');
    Route::post('launch', LaunchWebsite::class)->name('launch');
    Route::post('images/header', [UploadImagesToWebsite::class, 'header'])->name('header.images.store');
    Route::post('images/footer', [UploadImagesToWebsite::class, 'footer'])->name('footer.images.store');
    Route::post('images/favicon', [UploadImagesToWebsite::class, 'favicon'])->name('favicon.images.store');
    Route::post('images/sidebar', [UploadImagesToWebsite::class, 'sidebar'])->name('sidebar.images.store');
    Route::post('images/menu', [UploadImagesToWebsite::class, 'menu'])->name('menu.images.store');

    Route::post('/banner', StoreBanner::class)->name('banner.store');

    // LLMs.txt upload
    Route::post('llms-txt', StoreLlmsTxt::class)->name('llms_txt.store');
});

Route::patch('set-snapshot-website/{snapshot:id}/published', ApplyWebsiteMenuSnapshot::class)->name('website.set-snapshot-as-live')->withoutScopedBindings();
Route::patch('set-snapshot-website/{snapshot:id}/unpublished', [ApplyWebsiteMenuSnapshot::class, 'asUnpublished'])->name('website.set-snapshot-as-unpublished')->withoutScopedBindings();

Route::name('webpage.')->prefix('webpage/{webpage:id}')->group(function () {
    Route::post('lock', LockWebpage::class)->name('lock')->withoutScopedBindings();
    Route::post('unlock', UnlockWebpage::class)->name('unlock')->withoutScopedBindings();
    Route::post('request-edit-access', RequestWebpageEditAccess::class)->name('edit_access.request')->withoutScopedBindings();
    Route::post('approve-edit-access', ApproveWebpageEditAccess::class)->name('edit_access.approve')->withoutScopedBindings();
    Route::post('decline-edit-access', DeclineWebpageEditAccess::class)->name('edit_access.decline')->withoutScopedBindings();
});

Route::name('webpage.')->prefix('webpage/{webpage:id}')->middleware(EnsureWebpageIsNotLocked::class)->group(function () {
    Route::patch('', UpdateWebpage::class)->name('update')->withoutScopedBindings();
    Route::patch('page-style', UpdateWebpagePageStyle::class)->name('page_style.update')->withoutScopedBindings();
    Route::patch('web-block-check', WebpageWorkshopCheckWebBlock::class)->name('web_block_check');
    Route::patch('delete', DeleteWebpage::class)->name('delete');
    Route::post('publish', PublishWebpage::class)->name('publish');
    Route::post('publish-schedule', ScheduleWebpagePublish::class)->name('publish_schedule.store')->withoutScopedBindings();
    Route::delete('publish-schedule', CancelWebpagePublishSchedule::class)->name('publish_schedule.delete')->withoutScopedBindings();
    Route::post('web-block/{modelHasWebBlock:id}/repair-base64-file', RepairWebpageBase64File::class)->name('web_block.repair_base64_file');
    Route::post('web-block', StoreModelHasWebBlock::class)->name('web_block.store');
    Route::post('web-block/{modelHasWebBlock:id}/duplicate', DuplicateModelHasWebBlock::class)->name('web_block.duplicate')->withoutScopedBindings();
    Route::post('reorder-web-blocks', ReorderWebBlocks::class)->name('reorder_web_blocks');
    Route::post('set-snapshot/{snapshot:id}', SetSnapshotAsLive::class)->name('set-snapshot-as-live')->withoutScopedBindings();

    Route::post('store-as-template', StoreWebLayoutTemplate::class)->name('store_as_template');
    Route::post('apply-template', ApplyWebLayoutTemplate::class)->name('apply_template');
});

Route::delete('{template:id}/delete-template', DeleteWebLayoutTemplate::class)->name('web_layout_template.delete');

Route::patch('website/{website:id}/bulk-offline-webpages', SetWebpageOfflineBulk::class)->name('webpage.set_offline_bulk');
Route::patch('website/{website:id}/bulk-blog-category-webpages', SetBlogWebpagesCategoryBulk::class)->name('webpage.set_blog_category_bulk');

Route::name('redirect.')->prefix('redirect/{redirect:id}')->group(function () {
    Route::patch('', UpdateRedirect::class)->name('update');
    Route::delete('', DeleteRedirect::class)->name('delete');
});

Route::name('model_has_web_block.')->prefix('model-has-web-block')->middleware(EnsureWebpageIsNotLocked::class)->group(function () {
    Route::patch('bulk', BulkUpdateModelHasWebBlocks::class)->name('bulk.update');
    Route::prefix('{modelHasWebBlocks:id}')->group(function () {
        Route::patch('', UpdateModelHasWebBlocks::class)->name('update');
        Route::delete('', DeleteModelHasWebBlocks::class)->name('delete');
        Route::post('images', UploadImagesToModelHasWebBlocks::class)->name('images.store');
        Route::post('videos', UploadVideoToModelHasWebBlocks::class)->name('videos.store');
        Route::post('social-videos', ImportSocialVideoToModelHasWebBlocks::class)->name('social_videos.store');
        Route::post('replace-content/{source:id}', ReplaceModelHasWebBlockContent::class)->name('replace_content')->withoutScopedBindings();
    });
});

Route::patch('/web-user/{webUser:id}', UpdateWebUser::class)->name('web-user.update');
Route::delete('/web-user/{webUser:id}', DeleteWebUser::class)->name('web-user.delete');

Route::name('customer.')->prefix('customer/{customer:id}')->group(function () {
    Route::post('', [StoreWebUser::class, 'inCustomer'])->name('web-user.store');
    Route::post('anonymise', AnonymiseCustomer::class)->name('anonymise');
    Route::post('unsubscribe-marketing', UnsubscribeCustomerFromMarketing::class)->name('unsubscribe_marketing');
    Route::post('delivery-address', AddDeliveryAddressToCustomer::class)->name('address.store');
    Route::patch('address/update', UpdateCustomerAddress::class)->name('address.update');
    Route::delete('address/{address:id}/delete', [DeleteCustomerDeliveryAddress::class, 'inCustomer'])->name('delivery-address.delete')->withoutScopedBindings();
    Route::post('attachment/attach', [AttachAttachmentToModel::class, 'inCustomer'])->name('attachment.attach');
    Route::delete('attachment/{attachment:id}/detach', [DetachAttachmentFromModel::class, 'inCustomer'])->name('attachment.detach')->withoutScopedBindings();
    Route::post('email-chat', StartCustomerEmailChat::class)->name('email_chat.store');
    Route::post('order', [StoreOrder::class, 'inCustomer'])->name('order.store')->middleware(EnsureHubPartnerOrderFromShoppingList::class);
    Route::post('submitted-order', StoreSubmittedOrder::class)->name('submitted_order.store');
    Route::post('product-from-artefact', StoreCustomerProductFromArtefact::class)->name('product_from_artefact.store');
    Route::post('tags/store', [StoreTag::class, 'inCustomer'])->name('tags.store');
    Route::patch('tags/{tag:id}/update', [UpdateTag::class, 'inCustomer'])->name('tags.update');
    Route::delete('tags/{tag:id}/delete', [DeleteTag::class, 'inCustomer'])->name('tags.delete');
    Route::post('tags/attach', [AttachTagsToModel::class, 'inCustomer'])->name('tags.attach');
    Route::delete('tags/{tag:id}/detach', [DetachTagFromModel::class, 'inCustomer'])->name('tags.detach');
    Route::post('insert-file', StoreCustomerInsertFile::class)->name('insert_file.store');
    Route::patch('insert-file/{customerLeaflet:id}/default', SetDefaultCustomerInsertFile::class)->name('insert_file.set_default')->withoutScopedBindings();
    Route::delete('insert-file/{customerLeaflet:id}', DeleteCustomerInsertFile::class)->name('insert_file.delete')->withoutScopedBindings();
    Route::get('insert-file/{customerLeaflet:id}/download', DownloadCustomerInsertFile::class)->name('insert_file.download')->withoutScopedBindings();
});

Route::name('customer_sales_channel.')->prefix('customer-sales-channel/{customerSalesChannel:id}')->group(function () {
    Route::post('portfolio-multiple-manual', StoreMultiplePortfolios::class)->name('portfolio.store_multiple_manual');
    Route::post('portfolios-bulk-import', ImportBulkPortfolios::class)->name('portfolios.bulk_import');
    Route::post('client', StoreCustomerClient::class)->name('client.store');
    Route::delete('delete', CloseCustomerSalesChannel::class)->name('delete');
    Route::patch('reset-shopify', ResetShopifyChannel::class)->name('shopify_reset');
    Route::patch('force-sync-portfolios', ForceSyncCustomerSalesChannelPortfolios::class)->name('force_sync_portfolios');
    Route::patch('settings', UpdateCustomerSalesChannelSettings::class)->name('settings.update');
});

Route::post('{shop:id}/purge', StorePurge::class)->name('purge.store');
Route::patch('purge/{purge:id}/update', UpdatePurge::class)->name('purge.update');

Route::name('customer_client.')->prefix('customer-client/{customerClient:id}')->group(function () {
    Route::patch('/', UpdateCustomerClient::class)->name('update');
    Route::post('order', [StoreOrder::class, 'inCustomerClient'])->name('order.store');
});

Route::post('/supplier', StoreSupplier::class)->name('supplier.store');
Route::patch('/supplier/{supplier:id}', UpdateSupplier::class)->name('supplier.update');
Route::patch('/supplier/{supplier:id}/archive', DeactivateSupplier::class)->name('supplier.archive');
Route::patch('/supplier/{supplier:id}/unarchive', ReactivateSupplier::class)->name('supplier.unarchive');
Route::post('/supplier/{supplier:id}/share-links', StoreSupplierShareLink::class)->name('supplier.share_links.store');
Route::post('/supplier-share-links/{supplierShareLink:id}/revoke', RevokeSupplierShareLink::class)->name('supplier_share_link.revoke');
Route::post('/supplier/{supplier:id}/portal-emails', StoreSupplierPortalEmail::class)->name('supplier.portal_emails.store');
Route::post('/supplier-submissions/{supplierSubmission:id}/decide', DecideSupplierSubmission::class)->name('supplier_submission.decide');
Route::patch('/supplier-portal-settings', UpdateSupplierPortalSettings::class)->name('supplier_portal_settings.update');
Route::post('/supplier-mailshots', StoreSupplierMailshot::class)->name('supplier_mailshot.store');
Route::post('/supplier-mailshots/{mailshot:id}/send', SendSupplierMailshot::class)->name('supplier_mailshot.send');
Route::post('/supplier/{supplier:id}/change-request', StoreSupplierChangeRequest::class)->name('supplier.change_request.store');
Route::patch('/supplier-change-request/{supplierChangeRequest:id}/decide', DecideSupplierChangeRequest::class)->name('supplier_change_request.decide');
Route::patch('/supplier-products/state', BulkUpdateSupplierProductsState::class)->name('supplier-products.state.update');
Route::patch('/supplier-products/minimum-carton-order', BulkUpdateSupplierProductsMinimumCartonOrder::class)->name('supplier-products.minimum_carton_order.update');
Route::patch('/suppliers/relationship-contact', SetSuppliersRelationshipContact::class)->name('suppliers.relationship_contact.update');
Route::patch('/supplier-product/{supplierProduct:id}', UpdateSupplierProduct::class)->name('supplier-product.update');
Route::patch('/org-supplier-product/{orgSupplierProduct:id}', UpdateOrgSupplierProduct::class)->name('org_supplier_product.update');
Route::patch('/org-supplier-product/{orgSupplierProduct:id}/minimum-carton-order', UpdateOrgSupplierProductMinimumCartonOrder::class)->name('org_supplier_product.minimum_carton_order.update');
Route::post('/org-supplier-product/{orgSupplierProduct:id}/minimum-poke', PokeOrganisationsForMinimumOrder::class)->name('org_supplier_product.minimum_poke');
Route::post('/supplier-product/{supplierProduct:id}/upload-images', UploadImagesToSupplierProduct::class)->name('supplier-product.upload_images');
Route::delete('/supplier-product/{supplierProduct:id}/detach-image/{media:id}', DeleteImageFromSupplierProduct::class)->name('supplier-product.detach_image')->withoutScopedBindings();
Route::post('/org-supplier-product/{orgSupplierProduct:id}/upload-images', [UploadImagesToSupplierProduct::class, 'inOrgSupplierProduct'])->name('org_supplier_product.upload_images');
Route::delete('/org-supplier-product/{orgSupplierProduct:id}/detach-image/{media:id}', [DeleteImageFromSupplierProduct::class, 'inOrgSupplierProduct'])->name('org_supplier_product.detach_image')->withoutScopedBindings();

Route::patch('/org-supplier/{orgSupplier:id}', UpdateOrgSupplier::class)->name('org_supplier.update');

Route::patch('/org-agent/{orgAgent:id}', UpdateOrgAgent::class)->name('org_agent.update');

Route::name('production.')->prefix('production/{production:id}')->group(function () {
    Route::post('job-order', StoreJobOrder::class)->name('job-order.store');
    Route::post('raw-materials-upload', ImportRawMaterial::class)->name('raw_materials.upload');
    Route::post('raw-materials', StoreRawMaterial::class)->name('raw-materials.store');
    Route::patch('raw-materials/{rawMaterial:id}', UpdateRawMaterial::class)->name('raw-materials.update');
    Route::post('manufacture-tasks', StoreManufactureTask::class)->name('manufacture_tasks.store');
    Route::patch('manufacture-tasks/{manufactureTask:id}', UpdateManufactureTask::class)->name('manufacture_tasks.update');
    Route::post('artefacts', StoreArtefact::class)->name('artefacts.store');
    Route::patch('artefacts/{artefact:id}', UpdateArtefact::class)->name('artefacts.update');
    Route::post('artefact-departments', StoreArtefactDepartment::class)->name('artefact_departments.store');
    Route::post('artefacts/move-to-department', MoveArtefactsToDepartment::class)->name('artefacts.move_to_department');
    Route::post('artefact-families', StoreArtefactFamily::class)->name('artefact_families.store');
    Route::post('artefacts/move-to-family', MoveArtefactsToFamily::class)->name('artefacts.move_to_family');
    Route::post('artefacts/batch-size', SetArtefactsBatchSize::class)->name('artefacts.set_batch_size');
    Route::post('artefacts/shelf-life', SetArtefactsShelfLife::class)->name('artefacts.set_shelf_life');
    Route::post('artefacts/recipe', SetArtefactsRecipe::class)->name('artefacts.set_recipe');
    Route::post('artefacts/mix-batch', SetArtefactsMixBatch::class)->name('artefacts.set_mix_batch');
    Route::post('artefacts/step-development', SetArtefactsStepDevelopment::class)->name('artefacts.set_step_development');
    Route::post('artefacts/state', SetArtefactsState::class)->name('artefacts.set_state');
    Route::post('artefacts/{artefact:id}/launch', LaunchArtefact::class)->name('artefacts.launch')->withoutScopedBindings();
    Route::post('artefacts/{artefact:id}/rerate-as-development', RerateArtefactSessionsAsDevelopment::class)->name('artefacts.rerate_as_development')->withoutScopedBindings();
    Route::post('artefacts/{artefact:id}/cancel-development', CancelArtefactDevelopment::class)->name('artefacts.cancel_development')->withoutScopedBindings();
    Route::post('artefacts/{artefact:id}/branch', BranchArtefact::class)->name('artefacts.branch')->withoutScopedBindings();
    Route::post('artefacts/{artefact:id}/merge-back', MergeArtefactBranch::class)->name('artefacts.merge_back')->withoutScopedBindings();
    Route::post('trial-run', StoreTrialRunJobOrder::class)->name('trial_run.store');
    Route::post('artefact-families/move-to-department', MoveArtefactFamiliesToDepartment::class)->name('artefact_families.move_to_department');
    Route::post('artefact-upload', ImportArtefact::class)->name('artefacts.upload');
});

Route::patch('/job-order/{jobOrder:id}', UpdateJobOrder::class)->name('job-order.update');
Route::post('/job-order/{jobOrder:id}/item', StoreJobOrderItem::class)->name('job-order.item.store')->withoutScopedBindings();
Route::patch('/job-order-item/{jobOrderItem:id}', UpdateJobOrderItem::class)->name('job-order-item.update')->withoutScopedBindings();
Route::patch('/job-order-item/{jobOrderItem:id}/split', SplitJobOrderItem::class)->name('job-order-item.split')->withoutScopedBindings();
Route::delete('/job-order-item/{jobOrderItem:id}', DeleteJobOrderItem::class)->name('job-order-item.delete')->withoutScopedBindings();
Route::patch('/job-order/{jobOrder:id}/confirm', ConfirmJobOrder::class)->name('job-order.confirm')->withoutScopedBindings();
Route::post('/job-order/{jobOrder:id}/trial-run-formulation', RecordTrialRunFormulation::class)->name('job-order.trial_run_formulation')->withoutScopedBindings();
Route::patch('/job-order/{jobOrder:id}/receive', ReceiveJobOrderIntoStock::class)->name('job-order.receive')->withoutScopedBindings();
Route::patch('/job-order/{jobOrder:id}/hold', HoldJobOrder::class)->name('job-order.hold')->withoutScopedBindings();
Route::patch('/job-order/{jobOrder:id}/cancel', CancelJobOrder::class)->name('job-order.cancel')->withoutScopedBindings();
Route::patch('/manufacture-task-session/{manufactureTaskSession:id}/void', VoidManufactureTaskSession::class)->name('manufacture-task-session.void')->withoutScopedBindings();
Route::patch('/manufacture-task-session/{manufactureTaskSession:id}/undo-preparation-move', UndoManufacturePreparationMove::class)->name('manufacture-task-session.undo_preparation_move')->withoutScopedBindings();
Route::patch('/manufacture-task-session/{manufactureTaskSession:id}/correct', CorrectManufactureTaskSessionQuantity::class)->name('manufacture-task-session.correct')->withoutScopedBindings();
Route::patch('/manufacture-task-session/{manufactureTaskSession:id}/times', EditManufactureTaskSessionTimes::class)->name('manufacture-task-session.times')->withoutScopedBindings();
Route::patch('/manufacture-task-session/{manufactureTaskSession:id}/band', OverrideManufactureTaskSessionBand::class)->name('manufacture-task-session.band')->withoutScopedBindings();
Route::patch('/manufacture-task-session/{manufactureTaskSession:id}/under-target-review', ReviewUnderTargetManufactureTaskSession::class)->name('manufacture-task-session.under_target_review')->withoutScopedBindings();
Route::patch('/manufacture-task-session/{manufactureTaskSession:id}/acknowledge-shift-end', AcknowledgeManufactureTaskSessionShiftEnd::class)->name('manufacture-task-session.acknowledge_shift_end')->withoutScopedBindings();
Route::patch('/manufacture-artisan-day/{manufactureArtisanDay:id}/resolve', ResolveManufactureArtisanDay::class)->name('manufacture-artisan-day.resolve')->withoutScopedBindings();
Route::patch('/manufacture-payroll-adjustment/{manufacturePayrollAdjustment:id}/approve', ApproveManufacturePayrollAdjustment::class)->name('manufacture-payroll-adjustment.approve')->withoutScopedBindings();
Route::post('/artefact/{artefact:id}/artisans', [AttachArtisan::class, 'inArtefact'])->name('artefact.artisans.attach')->withoutScopedBindings();
Route::delete('/artefact/{artefact:id}/artisans/{employee:id}', [DetachArtisan::class, 'inArtefact'])->name('artefact.artisans.detach')->withoutScopedBindings();
Route::post('/manufacture-task/{manufactureTask:id}/artisans', [AttachArtisan::class, 'inManufactureTask'])->name('manufacture_task.artisans.attach')->withoutScopedBindings();
Route::delete('/manufacture-task/{manufactureTask:id}/artisans/{employee:id}', [DetachArtisan::class, 'inManufactureTask'])->name('manufacture_task.artisans.detach')->withoutScopedBindings();
Route::post('/artefact/{artefact:id}/manufacture-task/attach', AttachManufactureTaskToArtefact::class)->name('artefact.manufacture-task.attach')->withoutScopedBindings();
Route::delete('/artefact/{artefact:id}/recipe-step/{recipeStep:id}', DetachManufactureTaskFromArtefact::class)->name('artefact.recipe-step.detach')->withoutScopedBindings();
Route::post('/artefact/{artefact:id}/manufacture-task/{manufactureTask:id}/tiers', SetManufactureStepTiers::class)->name('artefact.manufacture-task.tiers')->withoutScopedBindings();
Route::post('/recipe-step/{recipeStep:id}/raw-material/attach', AttachRawMaterialToRecipeStep::class)->name('recipe-step.raw-material.attach')->withoutScopedBindings();
Route::delete('/recipe-step/{recipeStep:id}/raw-material/{rawMaterial:id}', DetachRawMaterialFromRecipeStep::class)->name('recipe-step.raw-material.detach')->withoutScopedBindings();
Route::post('/artefact/{artefact:id}/recipe-quantities/confirm', ConfirmArtefactRecipeQuantities::class)->name('artefact.recipe_quantities.confirm')->withoutScopedBindings();

Route::post('/artefact/{artefact:id}/compliance-item', StoreArtefactComplianceItem::class)->name('artefact.compliance-item.store')->withoutScopedBindings();
Route::patch('/compliance-item/{artefactComplianceItem:id}', UpdateArtefactComplianceItem::class)->name('artefact.compliance-item.update')->withoutScopedBindings();
Route::delete('/compliance-item/{artefactComplianceItem:id}', DeleteArtefactComplianceItem::class)->name('artefact.compliance-item.delete')->withoutScopedBindings();
Route::post('/job-order-item-task/{jobOrderItemTask:id}/session', StartManufactureTaskSession::class)->name('job-order-item-task.session.store')->withoutScopedBindings();
Route::post('/production/{production:id}/combined-task', CombineJobOrderItemTasks::class)->name('production.combined_task.store')->withoutScopedBindings();
Route::post('/production/{production:id}/materials-check', SubmitMaterialsCheck::class)->name('production.materials_check.submit')->withoutScopedBindings();
Route::patch('/production/{production:id}/materials-check/checker', AssignMaterialsChecker::class)->name('production.materials_check.checker')->withoutScopedBindings();
Route::post('/production/{production:id}/material-requests', StoreManualProductionMaterialRequest::class)->name('production.material_requests.store')->withoutScopedBindings();
Route::patch('/production/{production:id}/material-request-items/{productionMaterialRequestItem:id}', UpdateProductionMaterialRequestItem::class)->name('production.material_request_items.update')->withoutScopedBindings();
Route::post('/production/{production:id}/material-request-items/{productionMaterialRequestItem:id}/cancel', CancelProductionMaterialRequestItem::class)->name('production.material_request_items.cancel')->withoutScopedBindings();
Route::post('/production/{production:id}/drop-points', StoreProductionDropPoint::class)->name('production.drop_points.store')->withoutScopedBindings();
Route::patch('/production/{production:id}/drop-points/{productionDropPoint:id}', UpdateProductionDropPoint::class)->name('production.drop_points.update')->withoutScopedBindings();
Route::patch('/production/{production:id}/drop-points-order', ReorderProductionDropPoints::class)->name('production.drop_points.reorder')->withoutScopedBindings();
Route::delete('/production/{production:id}/drop-points/{productionDropPoint:id}', DeleteProductionDropPoint::class)->name('production.drop_points.delete')->withoutScopedBindings();
Route::patch('/job-order-item-task/{jobOrderItemTask:id}/assign', AssignJobOrderItemTask::class)->name('job-order-item-task.assign')->withoutScopedBindings();
Route::patch('/job-order-item-task/{jobOrderItemTask:id}/split', SplitJobOrderItemTask::class)->name('job-order-item-task.split')->withoutScopedBindings();
Route::patch('/job-order-item-task/{jobOrderItemTask:id}/separate', SeparateJobOrderItemTasks::class)->name('job-order-item-task.separate')->withoutScopedBindings();
Route::patch('/manufacture-task-session/{manufactureTaskSession:id}/close', CloseManufactureTaskSession::class)->name('manufacture-task-session.close')->withoutScopedBindings();
Route::patch('/manufacture-task-session/{manufactureTaskSession:id}/continue-after-shift', ContinueManufactureTaskSessionAfterShift::class)->name('manufacture-task-session.continue_after_shift')->withoutScopedBindings();
Route::post('/production/{production:id}/break', StartManufactureBreak::class)->name('production.break.store')->withoutScopedBindings();
Route::post('/production/{production:id}/non-productive-session', StartManufactureNonProductiveSession::class)->name('production.non_productive_session.store')->withoutScopedBindings();
Route::post('/production/{production:id}/development-time', AddManufactureDevelopmentTime::class)->name('production.development_time.store')->withoutScopedBindings();
Route::post('/production/{production:id}/missed-session', AddMissedManufactureTaskSession::class)->name('production.missed_session.store')->withoutScopedBindings();
Route::patch('/production/{production:id}/artisan/{employee:id}/development-on-tablet', SetArtisanDevelopmentOnTablet::class)->name('production.artisan.development_on_tablet.update')->withoutScopedBindings();
Route::patch('/production/{production:id}/preparation-reasons', UpdateManufacturePreparationReasons::class)->name('production.preparation_reasons.update')->withoutScopedBindings();
Route::patch('/production/{production:id}/mix-batch-sizes', UpdateProductionMixBatchSizes::class)->name('production.mix_batch_sizes.update')->withoutScopedBindings();
Route::post('/production/{production:id}/day-plan', ProposeManufactureDayPlan::class)->name('production.day_plan.propose')->withoutScopedBindings();
Route::post('/production/{production:id}/artisan-exclusion', StoreArtisanExclusion::class)->name('production.artisan_exclusion.store')->withoutScopedBindings();
Route::delete('/artisan-exclusion/{artisanExclusion:id}', DeleteArtisanExclusion::class)->name('artisan_exclusion.delete')->withoutScopedBindings();
Route::patch('/production/{production:id}/day-plan-settings', SetDayPlanSettings::class)->name('production.day_plan_settings.update')->withoutScopedBindings();
Route::patch('/manufacture-day-plan/{manufactureDayPlan:id}', UpdateManufactureDayPlan::class)->name('manufacture_day_plan.update')->withoutScopedBindings();
Route::patch('/manufacture-day-plan/{manufactureDayPlan:id}/approve', ApproveManufactureDayPlan::class)->name('manufacture_day_plan.approve')->withoutScopedBindings();
Route::patch('/manufacture-day-plan-step/{manufactureDayPlanStep:id}', UpdateManufactureDayPlanStep::class)->name('manufacture_day_plan_step.update')->withoutScopedBindings();
Route::post('/manufacture-day-plan-step/{manufactureDayPlanStep:id}/share', ShareManufactureDayPlanStep::class)->name('manufacture_day_plan_step.share')->withoutScopedBindings();
Route::patch('/production/{production:id}/raw-material-batches', SetProductionRawMaterialBatches::class)->name('production.raw_material_batches.update')->withoutScopedBindings();
Route::patch('/production/{production:id}/pre-pick-shortfalls', SetProductionPrePickShortfalls::class)->name('production.pre_pick_shortfalls.update')->withoutScopedBindings();
Route::patch('/production/{production:id}/development-review-settings', SetDevelopmentReviewSettings::class)->name('production.development_review_settings.update')->withoutScopedBindings();
Route::post('/artefact/{artefact:id}/development-review', DecideArtefactDevelopmentReview::class)->name('artefact.development_review.decide')->withoutScopedBindings();
Route::post('/artefact/{artefact:id}/development-feedback', StoreArtefactDevelopmentFeedback::class)->name('artefact.development_feedback.store')->withoutScopedBindings();
Route::patch('/manufacture-break/{manufactureBreak:id}/end', EndManufactureBreak::class)->name('manufacture-break.end')->withoutScopedBindings();
Route::patch('/manufacture-break/{manufactureBreak:id}/correct-end', CorrectManufactureBreakEnd::class)->name('manufacture-break.correct_end')->withoutScopedBindings();

Route::patch('stored-items/{storedItem:id}', UpdateStoredItem::class)->name('stored-items.update');

Route::patch('stored-items/{storedItem:id}/mark-as-discontinuing', MarkStoredItemAsDiscontinuing::class)->name('stored-items.mark-as-discontinuing');
Route::post('pallet-return-leaflet/{palletReturnLeaflet:id}/print', PrintPalletReturnLeaflet::class)->name('pallet_return_leaflet.print');
Route::post('pallet-return-leaflet/{palletReturnLeaflet:id}/print-in-browser', PrintPalletReturnLeafletInBrowser::class)->name('pallet_return_leaflet.print_in_browser');
Route::post('stored-items/{storedItem:id}/attachment/attach', [AttachAttachmentToModel::class, 'inStoredItem'])->name('stored-items.attachment.attach');
Route::delete('stored-items/{storedItem:id}/attachment/{attachment:id}/detach', [DetachAttachmentFromModel::class, 'inStoredItem'])->name('stored-items.attachment.detach')->withoutScopedBindings();

Route::patch('/group-settings', UpdateGroupSettings::class)->name('group-settings.update');
Route::patch('/group/seo-api-budget', UpdateSeoApiBudget::class)->name('group.seo_api_budget.update');
Route::post('/group/seo-report-subscription', [ToggleSeoReportSubscription::class, 'inPortfolio'])->name('group.seo_report_subscription.toggle');
Route::post('/group/seo-sites', StoreSeoSite::class)->name('group.seo_site.store');
Route::patch('/group/seo-sites/{seoSite:id}', UpdateSeoSite::class)->name('group.seo_site.update');
Route::post('/group/seo-sites/{seoSite:id}/audits', StartSeoAudit::class)->name('group.seo_site.audit.store');
Route::post('/group/seo-sites/{seoSite:id}/competitors', StoreSeoCompetitor::class)->name('group.seo_site.competitor.store');
Route::post('/group/seo-sites/{seoSite:id}/tracked-keywords', StoreSeoTrackedKeyword::class)->name('group.seo_site.tracked_keyword.store');
Route::post('/group/seo-sites/{seoSite:id}/tracked-keywords/bulk', StoreSeoTrackedKeywords::class)->name('group.seo_site.tracked_keywords.bulk_store');
Route::delete('/group/seo-sites/{seoSite:id}/tracked-keywords', DeleteSeoTrackedKeywords::class)->name('group.seo_site.tracked_keywords.delete');
Route::post('/group/seo-sites/{seoSite:id}/keyword-tags', StoreSeoKeywordTag::class)->name('group.seo_site.keyword_tag.store');
Route::post('/group/seo-sites/{seoSite:id}/keyword-tags/assign', SetSeoKeywordTags::class)->name('group.seo_site.keyword_tags.assign');
Route::post('/group/seo-sites/{seoSite:id}/keyword-checks', CheckSeoKeywordsNow::class)->name('group.seo_site.keyword_checks.store');
Route::post('/group/seo-sites/{seoSite:id}/rank-checks', RunSeoRankChecks::class)->name('group.seo_site.rank_checks.store');
Route::post('/group/seo-sites/{seoSite:id}/backlink-fetch', RunSeoBacklinkFetch::class)->name('group.seo_site.backlink_fetch.store');
Route::post('/group/seo-sites/{seoSite:id}/ai-prompts', StoreSeoAiPrompt::class)->name('group.seo_site.ai_prompt.store');
Route::patch('/group/seo-sites/{seoSite:id}/ai-brand-names', UpdateSeoAiBrandNames::class)->name('group.seo_site.ai_brand_names.update');
Route::post('/group/seo-sites/{seoSite:id}/ai-visibility-run', RunSeoAiVisibility::class)->name('group.seo_site.ai_visibility_run.store');
Route::post('/group/seo-sites/{seoSite:id}/site-audit', StartSiteAudit::class)->name('group.seo_site.site_audit.store');
Route::post('/group/seo-sites/{seoSite:id}/content-briefs', [StoreSeoContentBrief::class, 'inSeoSite'])->name('group.seo_site.content_brief.store');
Route::post('/group/seo-sites/{seoSite:id}/report-subscription', ToggleSeoReportSubscription::class)->name('group.seo_site.report_subscription.toggle');
Route::post('/group/seo-sites/{seoSite:id}/search-console', ConnectSeoSiteSearchConsole::class)->name('group.seo_site.search_console.connect');
Route::delete('/group/seo-sites/{seoSite:id}/search-console', DisconnectSeoSiteSearchConsole::class)->name('group.seo_site.search_console.disconnect');
Route::post('/group/seo-sites/{seoSite:id}/ga4', ConnectSeoSiteGa4::class)->name('group.seo_site.ga4.connect');
Route::delete('/group/seo-sites/{seoSite:id}/ga4', DisconnectSeoSiteGa4::class)->name('group.seo_site.ga4.disconnect');

Route::patch('/{mailshot:id}/mailshot', UpdateMailshot::class)->name('shop.mailshot.update');
Route::patch('/{mailshot:id}/mailshot/url-utm', UpdateMailshotUrlUtm::class)->name('shop.mailshot.url-utm.update');
Route::patch('/{mailshot:id}/mailshot/utm-settings', UpdateMailshotUtmSettings::class)->name('shop.mailshot.utm-settings.update');

Route::name('email-templates.')->prefix('email-templates')->group(function () {
    Route::patch('{emailTemplate:id}/update', UpdateEmailTemplate::class)->name('content.update');
    Route::post('{emailTemplate:id}/images', [UploadImagesToEmail::class, 'inEmailTemplate'])->name('images.store');
    Route::post('{emailTemplate:id}/video-thumbnail', [StoreEmailVideoThumbnail::class, 'inEmailTemplate'])->name('video-thumbnail.store');
});

Route::patch('/guest/{guest:id}', UpdateGuest::class)->name('guest.update');
Route::post('/guest/', StoreGuest::class)->name('guest.store');
Route::delete('/guest/{guest:id}', DeleteGuest::class)->name('guest.delete');

Route::name('collection.')->prefix('collection/{collection:id}')->group(function () {
    Route::post('attach-models', AttachModelsToCollection::class)->name('attach-models');
    Route::patch('products-order', ReorderProductsInCollection::class)->name('products_order.update');
    Route::patch('families-order', ReorderFamiliesInCollection::class)->name('families_order.update');
    Route::patch('update', UpdateCollection::class)->name('update');
    Route::delete('detach-models', DetachModelFromCollection::class)->name('detach-models');
    Route::delete('delete', DeleteCollection::class)->name('delete');
    Route::patch('webpage-disable', DisableCollection::class)->name('webpage_disable');
    Route::patch('webpage-enable', EnableCollection::class)->name('webpage_enable');
});

Route::name('supplier.')->prefix('supplier/{supplier:id}')->group(function () {
    Route::post('supplier-product/import', ImportSupplierProducts::class)->name('supplier-product.import');
    Route::post('supplier-product/check-form', CheckSupplierProductForm::class)->name('supplier-product.check_form');
    Route::post('supplier-product/from-form', StoreSupplierProductFromForm::class)->name('supplier-product.store_from_form');
    Route::post('supplier-products/copy', [CopySupplierProductsToSupplier::class, 'inGroup'])->name('supplier_products.copy');
    Route::post('supplier-products/move', MoveSupplierProductsToSupplier::class)->name('supplier_products.move');
    Route::post('purchase-orders/import/preview', PreviewSupplierPurchaseOrderImport::class)->name('purchase_orders.import.preview');
    Route::post('purchase-orders/import', ImportSupplierPurchaseOrders::class)->name('purchase_orders.import');
});

Route::name('supplier_product_upload.')->prefix('supplier-product-upload/{upload:id}')->group(function () {
    Route::patch('record/{record:id}', UpdateSupplierProductUploadRecord::class)->name('record.update')->withoutScopedBindings();
    Route::patch('new-draft', SetSupplierProductUploadNewDraft::class)->name('new_draft');
    Route::post('import', ConfirmSupplierProductUpload::class)->name('import');
    Route::post('cancel', CancelSupplierProductUpload::class)->name('cancel');
});

Route::name('supplier.')->prefix('supplier/{supplier:id}')->group(function () {
    Route::post('attachment/attach', [AttachAttachmentToModel::class, 'inSupplier'])->name('attachment.attach');
    Route::delete('attachment/{attachment:id}/detach', [DetachAttachmentFromModel::class, 'inSupplier'])->name('attachment.detach')->withoutScopedBindings();
});

Route::delete('purchase-orders/empty', DeleteEmptyPurchaseOrders::class)->name('purchase-orders.empty.delete');

Route::name('purchase-order.')->prefix('purchase-order/{purchaseOrder:id}')->group(function () {
    Route::post('attachment/attach', [AttachAttachmentToModel::class, 'inPurchaseOrder'])->name('attachment.attach');
    Route::delete('attachment/{attachment:id}/detach', RemovePurchaseOrderAttachment::class)->name('attachment.detach')->withoutScopedBindings();
});

Route::delete('agent-payment/{agentPayment:id}', DeleteAgentPayment::class)->name('agent_payment.delete');
Route::patch('agent-payment/{agentPayment:id}', UpdateAgentLedgerEntry::class)->name('agent_payment.update');
Route::delete('supplier-payment/{supplierPayment:id}', DeleteSupplierPayment::class)->name('supplier_payment.delete');

Route::post('supplier/{supplier:id}/procurement-note', [StoreProcurementNote::class, 'inSupplier'])->name('supplier.procurement_note.store');
Route::post('supplier-product/{supplierProduct:id}/procurement-note', [StoreProcurementNote::class, 'inSupplierProduct'])->name('supplier-product.procurement_note.store');
Route::post('agent/{agent:id}/procurement-note', [StoreProcurementNote::class, 'inAgent'])->name('agent.procurement_note.store');
Route::post('agent/{agent:id}/ledger-entry', StoreAgentLedgerEntry::class)->name('agent.ledger_entry.store');
Route::post('agent/{agent:id}/money-request', StoreAgentMoneyRequest::class)->name('agent.money_request.store');
Route::post('agent/{agent:id}/money-request-expense', StoreAgentMoneyRequestExpense::class)->name('agent.money_request_expense.store');
Route::patch('agent/{agent:id}/money-request-skip', SkipAgentMoneyRequestLine::class)->name('agent.money_request_line.skip');
Route::patch('org-agent/{orgAgent:id}/agent-fee', UpdateOrgAgentFeePercentage::class)->name('org_agent.agent_fee.update');
Route::patch('agent/{agent:id}/monthly-billing', UpdateAgentMonthlyBilling::class)->name('agent.monthly_billing.update');
Route::post('agent/{agent:id}/commission-invoice', IssueAgentCommissionInvoiceNow::class)->name('agent.commission_invoice.store');
Route::post('agent-monthly-invoice/{agentMonthlyInvoice:id}/paid', MarkAgentMonthlyInvoicePaid::class)->name('agent_monthly_invoice.paid');
Route::patch('org-agent/{orgAgent:id}/cho-penalty', UpdateOrgAgentChoPenaltyPercentage::class)->name('org_agent.cho_penalty.update');
Route::patch('deposit-request/{depositRequest:id}/cancel', CancelAgentMoneyRequest::class)->name('deposit_request.cancel');
Route::patch('deposit-request/{depositRequest:id}/approve', ApproveAgentMoneyRequest::class)->name('deposit_request.approve');
Route::patch('deposit-request/{depositRequest:id}/reject', RejectAgentMoneyRequest::class)->name('deposit_request.reject');
Route::post('deposit-request/{depositRequest:id}/pay', PayAgentMoneyRequest::class)->name('deposit_request.pay');
Route::post('org-agent/{orgAgent:id}/money-requests/pay', PayAgentMoneyRequests::class)->name('org_agent.money_requests.pay');
Route::post('org-agent/{orgAgent:id}/money-requests/pay-from-bank/{bankTransaction}', PayAgentMoneyRequestsFromBank::class)->name('org_agent.money_requests.pay_from_bank');
Route::patch('org-agent/{orgAgent:id}/money-requests/bank-line/{bankTransaction}/dismiss', DismissAgentMoneyBankLine::class)->name('org_agent.money_requests.bank_line.dismiss');
Route::patch('org-agent/{orgAgent:id}/money-requests/bank-transfer/{agentPayment}/undo', UndoAgentMoneyBankTransfer::class)->name('org_agent.money_requests.bank_transfer.undo');
Route::post('deposit-request/{depositRequest:id}/remind', RemindAgentMoneyRequest::class)->name('deposit_request.remind');
Route::patch('supplier/{supplier:id}/advance-percentage', UpdateSupplierAdvancePercentage::class)->name('supplier.advance_percentage.update');
Route::patch('supplier/{supplier:id}/agent-fee', UpdateSupplierAgentFeePercentage::class)->name('supplier.agent_fee.update');
Route::patch('supplier/{supplier:id}/payment-route', UpdateSupplierPaymentRoute::class)->name('supplier.payment_route.update');
Route::patch('agent/{agent:id}/supplier-payment-route', [UpdateSupplierPaymentRoute::class, 'inAgent'])->name('agent.supplier_payment_route.update');
Route::patch('procurement-note/{procurementNote:id}', [UpdateProcurementNote::class, 'update'])->name('procurement_note.update');
Route::post('supplier/{supplier:id}/agreed-term', [StoreSupplierAgreedTerm::class, 'inSupplier'])->name('supplier.agreed_term.store');
Route::post('supplier-product/{supplierProduct:id}/agreed-term', [StoreSupplierAgreedTerm::class, 'inSupplierProduct'])->name('supplier-product.agreed_term.store');
Route::post('agent/{agent:id}/agreed-term', [StoreSupplierAgreedTerm::class, 'inAgent'])->name('agent.agreed_term.store');
Route::patch('agent/{agent:id}/packing-spec-cut-off', UpdateAgentPackingSpecCutOff::class)->name('agent.packing_spec_cut_off.update');
Route::post('agent/{agent:id}/skip-duplicate-suppliers', SkipAgentPossibleDuplicateSuppliers::class)->name('agent.duplicate_suppliers.skip');
Route::patch('supplier-agreed-term/{supplierAgreedTerm:id}/withdraw', [WithdrawSupplierAgreedTerm::class, 'withdraw'])->name('supplier_agreed_term.withdraw');
Route::post('supplier-agreement-versions', StoreSupplierAgreementVersion::class)->name('supplier_agreement_version.store');
Route::patch('supplier-agreement-versions/{supplierAgreementVersion:id}', UpdateSupplierAgreementVersion::class)->name('supplier_agreement_version.update');
Route::post('supplier-agreement-versions/{supplierAgreementVersion:id}/publish', PublishSupplierAgreementVersion::class)->name('supplier_agreement_version.publish');

Route::name('partner-truck.')->prefix('partner-truck/{orgPartner:id}/{date}')->group(function () {
    Route::patch('receive', ReceivePartnerTruck::class)->name('receive');
    Route::patch('close', ClosePartnerTruck::class)->name('close');
});

Route::name('stock-delivery.')->prefix('stock-delivery/{stockDelivery:id}')->group(function () {
    Route::post('note', [StoreProcurementNote::class, 'inStockDelivery'])->name('note.store');
    Route::post('goods-in-check', RecordStockDeliveryGoodsInCheck::class)->name('goods_in_check.store');
    Route::post('packing-checks', CreateStockDeliveryPackingChecks::class)->name('packing_checks.store');
    Route::post('agreed-terms/accept', [AcceptAgreedTermDifferences::class, 'inStockDelivery'])->name('agreed_terms.accept');
    Route::post('invoice', StoreActualStockDeliveryInvoice::class)->name('invoice.store');
    Route::post('agent-payment', StoreAgentPayment::class)->name('agent_payment.store');
    Route::post('supplier-payment', StoreSupplierPayment::class)->name('supplier_payment.store');
    Route::post('agent-invoice/approve-charges', ApproveAgentInvoiceCharges::class)->name('agent_invoice.approve_charges');
    Route::patch('update', UpdateStockDelivery::class)->name('update');
    Route::patch('dispatch', DispatchStockDelivery::class)->name('dispatch');
    Route::patch('undispatch', UndispatchStockDelivery::class)->name('undispatch');
    Route::patch('shipping-state', SetStockDeliveryShippingState::class)->name('shipping-state');
    Route::patch('receive', ReceiveStockDelivery::class)->name('receive');
    Route::patch('unreceive', UnreceiveStockDelivery::class)->name('unreceive');
    Route::patch('cancel', CancelStockDelivery::class)->name('cancel');
    Route::post('purchase-orders', AddPurchaseOrdersToStockDelivery::class)->name('purchase_orders.add');
    Route::post('purchase-order-items', AddPurchaseOrderItemsToStockDelivery::class)->name('purchase_order_items.add');
    Route::post('items-not-on-purchase-order', AddItemNotOnPurchaseOrderToStockDelivery::class)->name('items_not_on_purchase_order.add');
    Route::post('purchase-order-items/import/preview', PreviewStockDeliveryItemsImport::class)->name('purchase_order_items.import.preview');
    Route::delete('purchase-order-items/{purchaseOrderTransaction:id}', RemovePurchaseOrderItemFromStockDelivery::class)->name('purchase_order_items.remove')->withoutScopedBindings();
    Route::delete('purchase-orders/{purchaseOrder:id}', RemovePurchaseOrderFromStockDelivery::class)->name('purchase_orders.remove')->withoutScopedBindings();
    Route::delete('items', RemoveStockDeliveryItemsFromStockDelivery::class)->name('items.remove');
    Route::patch('items/shipping-state', SetStockDeliveryItemsShippingState::class)->name('items.shipping-state');
    Route::patch('close-booking-in', CloseStockDeliveryBookingIn::class)->name('close-booking-in');
    Route::patch('start-costing', StartStockDeliveryCosting::class)->name('start-costing');
    Route::patch('reopen-costing', ReopenStockDeliveryCosting::class)->name('reopen-costing');
    Route::patch('finish-costing', FinishStockDeliveryCosting::class)->name('finish-costing');
    Route::patch('distribute-extra-cost', DistributeStockDeliveryExtraCost::class)->name('distribute-extra-cost');
    Route::patch('customs', UpdateStockDeliveryCustoms::class)->name('customs.update');
    Route::patch('import-file', UpdateStockDeliveryImportFile::class)->name('import_file.update');
    Route::get('import-file/documents', DownloadStockDeliveryImportFileDocuments::class)->name('import_file.documents');
    Route::post('cost', StoreStockDeliveryCost::class)->name('cost.store');
    Route::delete('unbacked-costs', RemoveStockDeliveryUnbackedCosts::class)->name('unbacked-costs.remove');
    Route::post('cost/invoice', AttachStockDeliveryCostInvoice::class)->name('cost.invoice.attach');
    Route::post('feedback', StoreStockDeliveryFeedback::class)->name('feedback.store');
    Route::delete('', DeleteStockDelivery::class)->name('delete');
    Route::post('attachment/attach', [AttachAttachmentToModel::class, 'inStockDelivery'])->name('attachment.attach');
    Route::post('invoice/{media:id}/read', ReadStockDeliveryInvoice::class)->name('invoice.read')->withoutScopedBindings();
    Route::post('invoice/{media:id}/apply', ApplyStockDeliveryInvoiceCosting::class)->name('invoice.apply')->withoutScopedBindings();
    Route::post('service-invoice/read', [ReadStockDeliveryServiceInvoice::class, 'inUpload'])->name('service-invoice.read-upload');
    Route::post('service-invoice/{media:id}/read', ReadStockDeliveryServiceInvoice::class)->name('service-invoice.read')->withoutScopedBindings();
    Route::post('service-invoice/{media:id}/apply', ApplyStockDeliveryServiceInvoiceReading::class)->name('service-invoice.apply')->withoutScopedBindings();
    Route::delete('attachment/{attachment:id}/detach', [RemoveStockDeliveryAttachment::class, 'inStockDelivery'])->name('attachment.detach')->withoutScopedBindings();
    Route::patch('attachment/{attachment:id}', [UpdateModelAttachment::class, 'inStockDelivery'])->name('attachment.update')->withoutScopedBindings();
});

Route::name('stock_delivery_service_invoice.')->prefix('stock-delivery-service-invoice/{serviceInvoice:id}')->group(function () {
    Route::patch('update', UpdateStockDeliveryServiceInvoice::class)->name('update');
    Route::patch('paid', MarkStockDeliveryServiceInvoicePaid::class)->name('paid');
    Route::delete('', DeleteStockDeliveryServiceInvoice::class)->name('delete');
});

Route::name('stock-delivery-cost.')->prefix('stock-delivery-cost/{stockDeliveryCost:id}')->group(function () {
    Route::patch('update', UpdateStockDeliveryCost::class)->name('update');
    Route::delete('', DeleteStockDeliveryCost::class)->name('delete');
    Route::delete('attachment/{attachment:id}', [RemoveStockDeliveryAttachment::class, 'inStockDeliveryCost'])->name('attachment.remove')->withoutScopedBindings();
});

Route::post('stock-delivery-packing-check/{stockDeliveryPackingCheck:id}', RecordStockDeliveryPackingCheck::class)->name('stock_delivery_packing_check.record');

Route::name('stock-delivery-item.')->prefix('stock-delivery-item/{stockDeliveryItem:id}')->group(function () {
    Route::post('feedback', StoreStockDeliveryItemFeedback::class)->name('feedback.store');
    Route::patch('confirm', UpdateStateToConfirmedStockDeliveryItem::class)->name('confirm')->withoutScopedBindings();
    Route::patch('ready-to-ship', UpdateStateToReadyToShipStockDeliveryItem::class)->name('ready-to-ship')->withoutScopedBindings();
    Route::patch('step-back-shipping-state', StepBackStockDeliveryItemShippingState::class)->name('step-back-shipping-state')->withoutScopedBindings();
    Route::patch('set-checked', SetStockDeliveryItemCheckedQuantity::class)->name('set-checked')->withoutScopedBindings();
    Route::patch('set-all-checked', SetStockDeliveryItemAsChecked::class)->name('set-all-checked')->withoutScopedBindings();
    Route::patch('remainder-not-received', SetStockDeliveryItemRemainderNotReceived::class)->name('remainder-not-received')->withoutScopedBindings();
    Route::patch('batches', SetStockDeliveryItemBatches::class)->name('batches')->withoutScopedBindings();
    Route::patch('place', UpsertStockDeliveryItemPlaced::class)->name('place')->withoutScopedBindings();
    Route::patch('place-all', SetStockDeliveryItemAsPlaced::class)->name('place-all')->withoutScopedBindings();
    Route::patch('update-cost', UpdateStockDeliveryItemCost::class)->name('update-cost')->withoutScopedBindings();
    Route::post('resolve-discrepancy', ResolveStockDeliveryItemDiscrepancy::class)->name('resolve-discrepancy')->withoutScopedBindings();
    Route::patch('customs-line', SetStockDeliveryItemCustomsLine::class)->name('customs-line')->withoutScopedBindings();
    Route::patch('cbm-in-container', SetStockDeliveryItemCbmInContainer::class)->name('cbm-in-container')->withoutScopedBindings();
    Route::patch('change-quantity', ChangeStockDeliveryItemQuantity::class)->name('change-quantity')->withoutScopedBindings();
    Route::patch('packed-inside', SetStockDeliveryItemPackedInside::class)->name('packed-inside')->withoutScopedBindings();
});

Route::post('stock-delivery-claim/{stockDeliveryClaim:id}/update', UpdateStockDeliveryClaim::class)->name('stock-delivery-claim.update');

Route::name('stock-delivery-feedback.')->prefix('stock-delivery-feedback/{stockDeliveryFeedback:id}')->group(function () {
    Route::patch('', UpdateStockDeliveryFeedback::class)->name('update');
    Route::post('instruction', CreateSupplierInstructionFromFeedback::class)->name('instruction.store');
});

Route::name('stock-delivery-item-feedback.')->prefix('stock-delivery-item-feedback/{stockDeliveryItemFeedback:id}')->group(function () {
    Route::patch('', UpdateStockDeliveryItemFeedback::class)->name('update');
    Route::delete('', DeleteStockDeliveryItemFeedback::class)->name('delete');
    Route::post('instruction', CreateSupplierInstructionFromItemFeedback::class)->name('instruction.store');
});

Route::name('org-supplier.')->prefix('org-supplier/{orgSupplier:id}')->group(function () {
    Route::post('purchase-order/store', [StorePurchaseOrder::class, 'inOrgSupplier'])->name('purchase-order.store');
});
Route::name('org-partner.')->prefix('org-partner/{orgPartner:id}')->group(function () {
    Route::post('purchase-order/store', [StorePurchaseOrder::class, 'inOrgPartner'])->name('purchase-order.store');
    Route::post('rescue-purchase-order', StoreRescuePurchaseOrder::class)->name('rescue_purchase_order.store');
    Route::post('shopping-list-order', PreparePartnerShoppingListOrder::class)->name('shopping_list_order.store');
});

Route::name('purchase-order.')->prefix('purchase-order/{purchaseOrder:id}')->group(function () {
    Route::patch('update', UpdatePurchaseOrder::class)->name('update');
    Route::patch('reference', UpdatePurchaseOrderReference::class)->name('reference.update');
    Route::get('change-supplier', GetPurchaseOrderChangeSupplierOptions::class)->name('change_supplier.options');
    Route::patch('change-supplier', ChangePurchaseOrderSupplier::class)->name('change_supplier');
    Route::patch('journey-stage', UpdatePurchaseOrderJourneyStage::class)->name('journey_stage');
    Route::patch('stage', MarkPurchaseOrderStage::class)->name('stage');
    Route::patch('skip-stage', SkipPurchaseOrderStage::class)->name('skip_stage');
    Route::patch('reject-deposit-request', RejectPurchaseOrderSupplierDepositRequest::class)->name('deposit_request.reject');
    Route::patch('close-old', CloseOldPurchaseOrder::class)->name('close_old');
    Route::patch('undo-close-old', UndoCloseOldPurchaseOrder::class)->name('undo_close_old');
    Route::post('chase', StorePurchaseOrderChase::class)->name('chase.store');
    Route::post('compliance/{tradeUnit:id}', AttachPurchaseOrderComplianceDocument::class)->name('compliance.attach')->withoutScopedBindings();
    Route::patch('compliance/{tradeUnit:id}/check', CheckPurchaseOrderComplianceDocument::class)->name('compliance.check')->withoutScopedBindings();
    Route::post('payment', ConfirmPurchaseOrderPayment::class)->name('payment.confirm');
    Route::delete('payment/{depositPayment:id}', UndoPurchaseOrderPayment::class)->name('payment.undo');
    Route::post('balance-reminder', RemindPurchaseOrderBalancePayment::class)->name('balance_reminder.store');
    Route::delete('', DeletePurchaseOrder::class)->name('delete');
    Route::patch('submit', UpdatePurchaseOrderStateToSubmitted::class)->name('submit');
    Route::patch('ready-to-send', SetPurchaseOrderReadyToSend::class)->name('ready_to_send');
    Route::patch('undo-submit', UpdatePurchaseOrderStateToInProcess::class)->name('undo-submit');
    Route::post('note', [StoreProcurementNote::class, 'inPurchaseOrder'])->name('note.store');
    Route::post('agreed-terms/accept', [AcceptAgreedTermDifferences::class, 'inPurchaseOrder'])->name('agreed_terms.accept');
    Route::patch('confirm', UpdatePurchaseOrderStateToConfirmed::class)->name('confirm');
    Route::patch('undo-confirm', RevertPurchaseOrderToSubmitted::class)->name('undo-confirm');
    Route::patch('cancel', UpdatePurchaseOrderStateToCancelled::class)->name('cancel');
    Route::patch('undo-cancel', UpdatePurchaseOrderStateFromCancelled::class)->name('undo-cancel');
    Route::post('stock-delivery', StoreStockDeliveryFromPurchaseOrder::class)->name('stock-delivery.store');
    Route::post('transactions/upload', ImportPurchaseOrderTransactions::class)->name('transaction.upload');
    Route::post('transactions/{orgSupplierProduct:id}/store', StorePurchaseOrderTransaction::class)->name('transaction.store')->withoutScopedBindings();
    Route::post('transactions/org-stock/{orgStock:id}/store', [StorePurchaseOrderTransaction::class, 'inPartnerPurchaseOrder'])->name('transaction.store_org_stock')->withoutScopedBindings();
    Route::patch('transactions/{purchaseOrderTransaction:id}/update', UpdatePurchaseOrderTransaction::class)->name('transaction.update')->withoutScopedBindings();
    Route::delete('transactions/{purchaseOrderTransaction:id}/delete', DeletePurchaseOrderTransaction::class)->name('transaction.delete')->withoutScopedBindings();
    Route::patch('transactions/{purchaseOrderTransaction:id}/cancel', CancelPurchaseOrderTransaction::class)->name('transaction.cancel')->withoutScopedBindings();
    Route::post('transactions/{purchaseOrderTransaction:id}/undo-cancel', UndoCancelPurchaseOrderTransaction::class)->name('transaction.cancel.undo')->withoutScopedBindings();
    Route::get('transactions/move-suppliers', GetPurchaseOrderTransactionMoveSuppliers::class)->name('transaction.move.suppliers');
    Route::post('transactions/{purchaseOrderTransaction:id}/move', MovePurchaseOrderTransactionToSupplier::class)->name('transaction.move')->withoutScopedBindings();
    Route::post('transactions/move', MovePurchaseOrderTransactionsToSupplier::class)->name('transaction.move_many');
    Route::post('transactions/{purchaseOrderTransaction:id}/undo-move', UndoMovePurchaseOrderTransaction::class)->name('transaction.move.undo')->withoutScopedBindings();
    Route::get('transactions/pull-sources', GetPurchaseOrderPullSources::class)->name('transaction.pull.sources');
    Route::get('transactions/pull-lines', GetPurchaseOrderPullSourceLines::class)->name('transaction.pull.lines');
    Route::post('transactions/pull', PullPurchaseOrderTransactions::class)->name('transaction.pull');
    Route::get('transactions/split', GetBabyPurchaseOrderSplit::class)->name('transaction.split.show');
    Route::post('transactions/split', SplitPurchaseOrderTransactionsToBabyPurchaseOrder::class)->name('transaction.split');
    Route::get('transactions/price-requests', GetPurchaseOrderPriceRequests::class)->name('transaction.price_requests.index');
    Route::patch('transactions/price-requests', AnswerPurchaseOrderPriceRequests::class)->name('transaction.price_requests.answer');
    Route::post('transactions/{purchaseOrderTransaction:id}/price-change', AskPurchaseOrderTransactionPriceChange::class)->name('transaction.price_change.ask')->withoutScopedBindings();
    Route::patch('transactions/{purchaseOrderTransaction:id}/price-change', AnswerPurchaseOrderTransactionPriceChange::class)->name('transaction.price_change.answer')->withoutScopedBindings();
    Route::delete('transactions/{purchaseOrderTransaction:id}/price-change', CancelPurchaseOrderTransactionPriceChange::class)->name('transaction.price_change.cancel')->withoutScopedBindings();
    Route::post('transactions/{purchaseOrderTransaction:id}/quantity-change', AskPurchaseOrderTransactionQuantityChange::class)->name('transaction.quantity_change.ask')->withoutScopedBindings();
    Route::patch('transactions/{purchaseOrderTransaction:id}/quantity-change', AnswerPurchaseOrderTransactionQuantityChange::class)->name('transaction.quantity_change.answer')->withoutScopedBindings();
    Route::delete('transactions/{purchaseOrderTransaction:id}/quantity-change', CancelPurchaseOrderTransactionQuantityChange::class)->name('transaction.quantity_change.cancel')->withoutScopedBindings();
    Route::patch('transactions/{purchaseOrderTransaction:id}/agent-unit-expense', SetPurchaseOrderTransactionAgentUnitExpense::class)->name('transaction.agent_unit_expense')->withoutScopedBindings();
    Route::patch('transactions/{purchaseOrderTransaction:id}/pack', PackPurchaseOrderTransaction::class)->name('transaction.pack')->withoutScopedBindings();
    Route::patch('transactions/{purchaseOrderTransaction:id}/unpack', UnpackPurchaseOrderTransaction::class)->name('transaction.unpack')->withoutScopedBindings();
    Route::patch('transactions/pack', PackPurchaseOrderTransactions::class)->name('transaction.pack_many');
    Route::post('transactions/{purchaseOrderTransaction:id}/keep-at-agent', KeepPurchaseOrderTransactionAtAgent::class)->name('transaction.keep_at_agent')->withoutScopedBindings();
    Route::delete('transactions/{purchaseOrderTransaction:id}/keep-at-agent', UndoKeepPurchaseOrderTransactionAtAgent::class)->name('transaction.keep_at_agent.undo')->withoutScopedBindings();
    Route::post('transactions/{purchaseOrderTransaction:id}/replacement', StorePurchaseOrderTransactionReplacement::class)->name('transaction.replacement')->withoutScopedBindings();
    Route::post('transactions/replacements', StorePurchaseOrderTransactionReplacements::class)->name('transaction.replacement_many');
    Route::post('new-container', AddPurchaseOrderItemsToNewAgentContainer::class)->name('new_container');
});

Route::name('email.')->prefix('email/')->group(function () {
    Route::post('{email:id}/images', UploadImagesToEmail::class)->name('images.store');
    Route::post('{email:id}/video-thumbnail', StoreEmailVideoThumbnail::class)->name('video-thumbnail.store');
});

Route::name('rentals.')->prefix('rentals/')->group(function () {
    Route::patch('{rental:id}/update', UpdateRental::class)->name('update');
});

Route::name('invoice-category.')->prefix('invoice-category/')->group(function () {
    Route::patch('{invoiceCategory:id}/update', UpdateInvoiceCategory::class)->name('update');
});

Route::post('/outbox/{outbox:id}/mailshot', StoreMailshot::class)->name('outbox.mailshot.store');

Route::name('product_category.')->group(function () {
    Route::prefix('product_category/{productCategory:id}')->group(function () {
        Route::post('collection', [StoreCollection::class, 'inProductCategory'])->name('collection.store');
        Route::post('{collection:id}/attach-collection', AttachCollectionToModel::class)->name('collection.attach');
        Route::delete('{collection:id}/detach-collection', DetachCollectionFromModel::class)->name('collection.detach');
    });
    Route::post('{collection:id}/attach-parents', AttachMultipleParentsToACollection::class)->name('collection.attach_parents');
});

Route::post('family/{family:id}/move-products', UpdateMultipleProductsFamily::class)->name('family.move_products');
Route::post('department/{department:id}/move-families', AttachFamiliesToDepartment::class)->name('department.move_families');

Route::patch('product_category/{productCategory:id}/repair-products-images', RehydrateChildProductImages::class)->name('product_category.repair_product_images');
Route::patch('product/{product:id}/repair-images', HydrateProductImagesFromTradeUnits::class)->name('product.repair_product_images');


Route::name('model_has_content.')->prefix('model-has-content/{modelHasContent:id}')->group(function () {
    Route::patch('update', UpdateModelHasContent::class)->name('update');
    Route::delete('delete', DeleteModelHasContent::class)->name('delete');
});

Route::patch('artefact-department/{artefactDepartment:id}', UpdateArtefactDepartment::class)->name('artefact_department.update');
Route::patch('artefact-family/{artefactFamily:id}', UpdateArtefactFamily::class)->name('artefact_family.update');
Route::delete('artefact-family/{artefactFamily:id}', DeleteArtefactFamily::class)->name('artefact_family.delete');

Route::name('artefact.')->prefix('artefact/{artefact:id}')->group(function () {
    Route::post('label-sheet', PdfArtefactLabelSheet::class)->name('label_sheet');
    Route::post('labels', StoreArtefactLabel::class)->name('labels.store');
    Route::post('labels/{label:id}', UpdateArtefactLabel::class)->name('labels.update');
    Route::post('labels/{label:id}/publish', PublishArtefactLabel::class)->name('labels.publish');
    Route::post('labels/{label:id}/unpublish', UnpublishArtefactLabel::class)->name('labels.unpublish');
    Route::get('labels/{label:id}/pdf', DownloadArtefactLabelPdf::class)->name('labels.pdf');
    Route::delete('labels/{label:id}', DeleteArtefactLabel::class)->name('labels.delete');
    Route::post('labels/{label:id}/on-artwork', UpdateArtefactLabelOnArtwork::class)->name('labels.on_artwork');
    Route::post('tags/store', [StoreTag::class, 'inArtefact'])->name('tags.store');
    Route::patch('tags/{tag:id}/update', [UpdateTag::class, 'inArtefact'])->name('tags.update');
    Route::delete('tags/{tag:id}/delete', [DeleteTag::class, 'inArtefact'])->name('tags.delete');
    Route::post('tags/attach', [AttachTagsToModel::class, 'inArtefact'])->name('tags.attach');
    Route::delete('tags/{tag:id}/detach', [DetachTagFromModel::class, 'inArtefact'])->name('tags.detach');
});

Route::name('org_stock.')->prefix('org-stock/{orgStock:id}')->group(function () {
    Route::post('discontinue-suggestion', SuggestOrgStockDiscontinue::class)->name('discontinue_suggestion.store');
    Route::post('label-sheet', [PdfArtefactLabelSheet::class, 'inOrgStock'])->name('label_sheet');
    Route::post('labels', [StoreArtefactLabel::class, 'inOrgStock'])->name('labels.store');
    Route::post('labels/{label:id}', [UpdateArtefactLabel::class, 'inOrgStock'])->name('labels.update');
    Route::post('labels/{label:id}/publish', [PublishArtefactLabel::class, 'inOrgStock'])->name('labels.publish');
    Route::post('labels/{label:id}/unpublish', [UnpublishArtefactLabel::class, 'inOrgStock'])->name('labels.unpublish');
    Route::post('labels/{label:id}/on-artwork', [UpdateArtefactLabelOnArtwork::class, 'inOrgStock'])->name('labels.on_artwork');
    Route::get('labels/{label:id}/pdf', [DownloadArtefactLabelPdf::class, 'inOrgStock'])->name('labels.pdf');
    Route::delete('labels/{label:id}', [DeleteArtefactLabel::class, 'inOrgStock'])->name('labels.delete');
    Route::post('compliance-item', [StoreArtefactComplianceItem::class, 'inOrgStock'])->name('compliance-item.store');
});

Route::name('trade-unit.')->prefix('trade-unit/{tradeUnit}')->group(function () {
    Route::post('tags/store', [StoreTag::class, 'inTradeUnit'])->name('tags.store');
    Route::patch('tags/{tag:id}/update', [UpdateTag::class, 'inTradeUnit'])->name('tags.update');
    Route::delete('tags/{tag:id}/delete', [DeleteTag::class, 'inTradeUnit'])->name('tags.delete');
    Route::post('tags/attach', [AttachTagsToModel::class, 'inTradeUnit'])->name('tags.attach');
    Route::delete('tags/{tag:id}/detach', [DetachTagFromModel::class, 'inTradeUnit'])->name('tags.detach');

    Route::patch('translations', UpdateTradeUnitTranslations::class)->name('translations.update');
    Route::post('assign-next-barcode', AssignNextBarcodeToTradeUnit::class)->name('assign_next_barcode');
    Route::patch('tariff-code-override/{organisation:id}', SetTradeUnitTariffCodeOverride::class)->name('tariff_code_override.update')->withoutScopedBindings();
    Route::delete('tariff-code-override/{organisation:id}', DeleteTradeUnitTariffCodeOverride::class)->name('tariff_code_override.delete')->withoutScopedBindings();

    Route::post('brands/store', [StoreBrand::class, 'inTradeUnit'])->name('brands.store');
    Route::delete('brands/{brand:id}/delete', [DeleteBrand::class, 'inTradeUnit'])->name('brands.delete')->withoutScopedBindings();
    Route::patch('brands/{brand:id}/update', [UpdateBrand::class, 'inTradeUnit'])->name('brands.update')->withoutScopedBindings();
    Route::post('brands/attach', [AttachBrandToModel::class, 'inTradeUnit'])->name('brands.attach');
    Route::delete('brands/{brand:id}/detach', [DetachBrandFromModel::class, 'inTradeUnit'])->name('brands.detach');
});

Route::delete('access-token/{token:id}', DeleteUserAccessToken::class)->name('access_token.delete');

Route::post('shops/{shop}/poll/store', StorePoll::class)->name('poll.store');

Route::name('appointment.')->prefix('appointment/{appointment:id}')->group(function () {
    Route::patch('', UpdateAppointment::class)->name('update');
    Route::patch('accept', AcceptAppointment::class)->name('accept');
    Route::patch('decline', DeclineAppointment::class)->name('decline');
    Route::patch('reschedule', RescheduleAppointment::class)->name('reschedule');
});

Route::name('calendar_event.')->prefix('calendar-event/{calendarEvent:id}')->group(function () {
    Route::patch('', UpdateCalendarEvent::class)->name('update');
    Route::delete('', DeleteCalendarEvent::class)->name('delete');
});

Route::name('appointment_type.')->prefix('appointment-type/{appointmentType:id}')->group(function () {
    Route::patch('', UpdateAppointmentType::class)->name('update');
    Route::delete('', DeleteAppointmentType::class)->name('delete');
});

Route::name('poll.')->prefix('poll')->group(function () {
    Route::patch('{poll:id}/update', UpdatePoll::class)->name('update')->withoutScopedBindings();
    Route::delete('{poll:id}/delete', DeletePoll::class)->name('delete')->withoutScopedBindings();
});

Route::post('webpage/{webpage:id}/break-cache', BreakWebpageCache::class)->name('webpage.break_cache')->withoutScopedBindings();
Route::post('webpage/{webpage:id}/redirect', StoreRedirectFromWebpage::class)->name('webpage.redirect.store')->withoutScopedBindings();

Route::post('website/{website:id}/break-cache', BreakWebsiteCache::class)->name('website.break_cache')->withoutScopedBindings();
Route::post('website/{website:id}/redirect', StoreRedirectFromWebsite::class)->name('website.redirect.store')->withoutScopedBindings();

Route::delete('/shipment/{shipment:id}', DeleteShipment::class)->name('shipment.delete');
Route::patch('/shipment/{shipment:id}/tracking', CorrectShipmentTracking::class)->name('shipment.tracking.correct');
Route::patch('snapshot/{snapshot:id}/update', UpdateSnapshot::class)->name('snapshot.update');

Route::post('master-product-category/{masterProductCategory:id}/trade-units-for-creation', GetTradeUnitDataForMasterProductCreation::class)->name('master_product_category.product_creation_data')->withoutScopedBindings();

Route::post('translate/{languageFrom}/{languageTo}', Translate::class)->middleware('throttle:grp-ai-translate')->name('translate');

Route::prefix('charge/{charge:id}')->name('charge.')->group(function () {
    Route::patch('update', UpdateCharge::class)->name('update');
    Route::delete('delete', DeleteCharge::class)->name('delete');
});

Route::name('brand.')->prefix('brand')->group(function () {
    Route::post('store', StoreBrand::class)->name('store')->withoutScopedBindings();
    Route::patch('{brand:id}/update', UpdateBrand::class)->name('update')->withoutScopedBindings();
    Route::delete('{brand:id}/delete', DeleteBrand::class)->name('delete')->withoutScopedBindings();
    Route::patch('{brand:id}/attach-multiple', AttachBrandToMultipleModel::class)->name('brands.attach-multiple')->withoutScopedBindings();
});

Route::name('barcodes.')->prefix('barcode')->group(function () {
    Route::post('store', StoreBarcode::class)->name('store');
    Route::patch('{barcode:id}/update', UpdateBarcode::class)->name('update')->withoutScopedBindings();
});

Route::name('product_development.')->prefix('product-development')->group(function () {
    Route::post('store', StoreProductDevelopment::class)->name('store');
    Route::patch('{productDevelopment:id}/next-stage', MoveProductDevelopmentToNextStage::class)->name('next_stage')->withoutScopedBindings();
    Route::patch('{productDevelopment:id}/update', UpdateProductDevelopment::class)->name('update')->withoutScopedBindings();
    Route::patch('{productDevelopment:id}/cancel', CancelProductDevelopment::class)->name('cancel')->withoutScopedBindings();
    Route::patch('{productDevelopment:id}/kind', ChangeProductDevelopmentKind::class)->name('kind')->withoutScopedBindings();
    Route::patch('{productDevelopment:id}/members', SyncProductDevelopmentMembers::class)->name('members.sync')->withoutScopedBindings();
    Route::post('{productDevelopment:id}/files', UploadProductDevelopmentFiles::class)->name('files.upload')->withoutScopedBindings();
    Route::delete('brief-file/{productDevelopmentFile:id}', RemoveProductDevelopmentBriefFile::class)->name('brief_file.remove')->withoutScopedBindings();
    Route::patch('item/{productDevelopmentItem:id}/brief', UpdateProductDevelopmentItemBrief::class)->name('item.brief')->withoutScopedBindings();
    Route::patch('item/{productDevelopmentItem:id}/size', UpdateProductDevelopmentItemSize::class)->name('item.size')->withoutScopedBindings();
    Route::patch('{productDevelopment:id}/costing', UpdateProductDevelopmentCosting::class)->name('costing.update')->withoutScopedBindings();
    Route::patch('{productDevelopment:id}/costing-approval', ApproveProductDevelopmentCosting::class)->name('costing.approval')->withoutScopedBindings();
    Route::post('item/{productDevelopmentItem:id}/sample', StoreProductDevelopmentSample::class)->name('item.sample.store')->withoutScopedBindings();
    Route::post('item/{productDevelopmentItem:id}/formulation', StoreProductDevelopmentFormulation::class)->name('item.formulation.store')->withoutScopedBindings();
    Route::patch('formulation/{productDevelopmentFormulation:id}', UpdateProductDevelopmentFormulation::class)->name('formulation.update')->withoutScopedBindings();
    Route::delete('formulation/{productDevelopmentFormulation:id}', DeleteProductDevelopmentFormulation::class)->name('formulation.delete')->withoutScopedBindings();
    Route::post('formulation/{productDevelopmentFormulation:id}/artefact', CreateProductDevelopmentFormulationArtefact::class)->name('formulation.artefact')->withoutScopedBindings();
    Route::patch('sample/{productDevelopmentSample:id}', UpdateProductDevelopmentSample::class)->name('sample.update')->withoutScopedBindings();
    Route::patch('sample/{productDevelopmentSample:id}/submit', SubmitProductDevelopmentSample::class)->name('sample.submit')->withoutScopedBindings();
    Route::patch('sample/{productDevelopmentSample:id}/review', ReviewProductDevelopmentSample::class)->name('sample.review')->withoutScopedBindings();
    Route::delete('sample/{productDevelopmentSample:id}', CancelProductDevelopmentSample::class)->name('sample.cancel')->withoutScopedBindings();
    Route::post('sample/{productDevelopmentSample:id}/units', SetProductDevelopmentSampleUnits::class)->name('sample.units')->withoutScopedBindings();
    Route::post('sample/{productDevelopmentSample:id}/photos', UploadProductDevelopmentSamplePhotos::class)->name('sample.photos')->withoutScopedBindings();
    Route::delete('photo/{productDevelopmentFile:id}', RemoveProductDevelopmentPhoto::class)->name('photo.remove')->withoutScopedBindings();
    Route::post('{productDevelopment:id}/sample-job', CreateProductDevelopmentSampleJob::class)->name('sample_job.store')->withoutScopedBindings();
    Route::post('item/{productDevelopmentItem:id}/component', StoreProductDevelopmentComponent::class)->name('item.component.store')->withoutScopedBindings();
    Route::post('item/{productDevelopmentItem:id}/packaging-to-recipe', SendProductDevelopmentPackagingToRecipe::class)->name('item.packaging_to_recipe')->withoutScopedBindings();
    Route::patch('component/{productDevelopmentComponent:id}', UpdateProductDevelopmentComponent::class)->name('component.update')->withoutScopedBindings();
    Route::delete('component/{productDevelopmentComponent:id}', DeleteProductDevelopmentComponent::class)->name('component.delete')->withoutScopedBindings();
    Route::patch('component/{productDevelopmentComponent:id}/approval', ApproveProductDevelopmentComponent::class)->name('component.approval')->withoutScopedBindings();
    Route::patch('{productDevelopment:id}/component-purchase', ConfirmProductDevelopmentComponentPurchase::class)->name('component_purchase')->withoutScopedBindings();
    Route::patch('{productDevelopment:id}/component-purchase-order', LinkProductDevelopmentComponentPurchaseOrder::class)->name('component_purchase_order')->withoutScopedBindings();
    Route::post('{productDevelopment:id}/comments', StoreProductDevelopmentComment::class)->name('comments.store')->withoutScopedBindings();
    Route::patch('stage/{productDevelopmentStage:id}/due-date', UpdateProductDevelopmentStageDueDate::class)->name('stage.due_date')->withoutScopedBindings();
    Route::post('checklist-item/{productDevelopmentChecklistItem:id}/factory-photo', UploadProductDevelopmentFactoryPhoto::class)->name('checklist_item.factory_photo')->withoutScopedBindings();
    Route::patch('{productDevelopment:id}/checklist-items', UpdateProductDevelopmentChecklistItems::class)->name('checklist_items.update')->withoutScopedBindings();
    Route::patch('checklist-item/{productDevelopmentChecklistItem:id}', UpdateProductDevelopmentChecklistItem::class)->name('checklist_item.update')->withoutScopedBindings();
    Route::patch('item/{productDevelopmentItem:id}/on-label', UpdateProductDevelopmentItemOnLabel::class)->name('item.on_label')->withoutScopedBindings();
    Route::patch('{productDevelopment:id}/compliance-template', SetProductDevelopmentComplianceTemplate::class)->name('compliance_template')->withoutScopedBindings();
    Route::patch('item/{productDevelopmentItem:id}/supplier-product', LinkProductDevelopmentSupplierProduct::class)->name('item.supplier_product')->withoutScopedBindings();
    Route::patch('{productDevelopment:id}/purchase-order', LinkProductDevelopmentPurchaseOrder::class)->name('purchase_order')->withoutScopedBindings();
    Route::post('{productDevelopment:id}/purchase-order', StoreProductDevelopmentPurchaseOrder::class)->name('purchase_order.store')->withoutScopedBindings();
    Route::post('{productDevelopment:id}/remind', RemindProductDevelopmentMembers::class)->name('remind')->withoutScopedBindings();
    Route::patch('{productDevelopment:id}/sign-off', SignOffProductDevelopment::class)->name('sign_off')->withoutScopedBindings();
    Route::patch('{productDevelopment:id}/release-check', TickProductDevelopmentReleaseCheck::class)->name('release_check')->withoutScopedBindings();
    Route::patch('comment/{productDevelopmentComment:id}/status', UpdateProductDevelopmentCommentStatus::class)->name('comment.status')->withoutScopedBindings();
    Route::post('{productDevelopment:id}/design', StoreProductDevelopmentDesignVersion::class)->name('design.store')->withoutScopedBindings();
    Route::patch('design/{productDevelopmentDesignRound:id}', UpdateProductDevelopmentDesignVersion::class)->name('design.update')->withoutScopedBindings();
    Route::post('design/{productDevelopmentDesignRound:id}/artwork', UploadProductDevelopmentDesignArtwork::class)->name('design.artwork')->withoutScopedBindings();
    Route::patch('design/{productDevelopmentDesignRound:id}/submit', SubmitProductDevelopmentDesignVersion::class)->name('design.submit')->withoutScopedBindings();
    Route::patch('design/{productDevelopmentDesignRound:id}/review', ReviewProductDevelopmentDesignVersion::class)->name('design.review')->withoutScopedBindings();
    Route::post('{productDevelopment:id}/design-section', StoreProductDevelopmentDesignSection::class)->name('design_section.store')->withoutScopedBindings();
    Route::patch('design-section/{productDevelopmentDesignSection:id}', UpdateProductDevelopmentDesignSection::class)->name('design_section.update')->withoutScopedBindings();
    Route::delete('design-section/{productDevelopmentDesignSection:id}', DeleteProductDevelopmentDesignSection::class)->name('design_section.delete')->withoutScopedBindings();
    Route::patch('design-section/{productDevelopmentDesignSection:id}/supplier', SetProductDevelopmentDesignSectionSupplier::class)->name('design_section.supplier')->withoutScopedBindings();
    Route::patch('design-section/{productDevelopmentDesignSection:id}/prices', SetProductDevelopmentDesignSectionPrices::class)->name('design_section.prices')->withoutScopedBindings();
    Route::post('design-section/{productDevelopmentDesignSection:id}/purchase-order', StoreProductDevelopmentDesignSectionPurchaseOrder::class)->name('design_section.purchase_order')->withoutScopedBindings();
    Route::post('design-section/{productDevelopmentDesignSection:id}/artwork', UploadProductDevelopmentArtwork::class)->name('design_section.artwork.upload')->withoutScopedBindings();
    Route::post('design-section/{productDevelopmentDesignSection:id}/artwork/aiku', StartProductDevelopmentArtworkInAiku::class)->name('design_section.artwork.aiku')->withoutScopedBindings();
    Route::patch('artwork/{productDevelopmentArtwork:id}/layout', UpdateProductDevelopmentArtworkLayout::class)->name('artwork.layout')->withoutScopedBindings();
    Route::delete('artwork/{productDevelopmentArtwork:id}/aiku', CancelProductDevelopmentArtworkInAiku::class)->name('artwork.aiku.cancel')->withoutScopedBindings();
    Route::post('artwork/{productDevelopmentArtwork:id}/image', UploadProductDevelopmentDesignImage::class)->name('artwork.image')->withoutScopedBindings();
    Route::patch('artwork/{productDevelopmentArtwork:id}/submit', SubmitProductDevelopmentArtwork::class)->name('artwork.submit')->withoutScopedBindings();
    Route::patch('artwork/{productDevelopmentArtwork:id}/review', ReviewProductDevelopmentArtwork::class)->name('artwork.review')->withoutScopedBindings();
    Route::patch('artwork/{productDevelopmentArtwork:id}/compliance-ok', GiveProductDevelopmentArtworkComplianceOk::class)->name('artwork.compliance_ok')->withoutScopedBindings();
    Route::post('artwork/{productDevelopmentArtwork:id}/packaging-sample/photos', UploadProductDevelopmentPackagingSamplePhotos::class)->name('artwork.packaging_sample.photos')->withoutScopedBindings();
    Route::patch('artwork/{productDevelopmentArtwork:id}/packaging-sample', ReviewProductDevelopmentPackagingSample::class)->name('artwork.packaging_sample.review')->withoutScopedBindings();
    Route::post('artwork/{productDevelopmentArtwork:id}/trade-unit', CreateProductDevelopmentArtworkTradeUnit::class)->name('artwork.trade_unit')->withoutScopedBindings();
    Route::patch('artwork/{productDevelopmentArtwork:id}/price', SetProductDevelopmentArtworkPrice::class)->name('artwork.price')->withoutScopedBindings();
    Route::post('artwork/{productDevelopmentArtwork:id}/ai-check', CheckProductDevelopmentArtworkWithAi::class)->name('artwork.ai_check')->withoutScopedBindings();
    Route::post('item/{productDevelopmentItem:id}/label-translation', TranslateProductDevelopmentLabel::class)->name('item.label_translation.store')->withoutScopedBindings();
    Route::delete('label-translation/{labelTranslation:id}', DeleteProductDevelopmentLabelTranslation::class)->name('label_translation.delete')->withoutScopedBindings();
});

Route::patch('ingredient/{ingredient:id}/update', UpdateIngredient::class)->name('ingredient.update')->withoutScopedBindings();
Route::patch('ingredient/{ingredient:id}/merge', MergeIngredient::class)->name('ingredient.merge')->withoutScopedBindings();

Route::name('trade_unit_family.')->prefix('trade-unit-family')->group(function () {
    Route::post('store', StoreTradeUnitFamily::class)->name('store')->withoutScopedBindings();
    Route::patch('{tradeUnitFamily:id}/update', UpdateTradeUnitFamily::class)->name('update')->withoutScopedBindings();
    Route::post('{tradeUnitFamily:id}/attach-trade-units', AttachTradeUnitsToTradeUnitFamily::class)->name('attach_trade_units')->withoutScopedBindings();
    Route::post('{tradeUnitFamily:id}/attachment/attach', [AttachAttachmentToModel::class, 'inTradeUnitFamily'])->name('attachment.attach');
    Route::delete('{tradeUnitFamily:id}/attachment/{attachment:id}/detach', [DetachAttachmentFromModel::class, 'inTradeUnitFamily'])->name('attachment.detach')->withoutScopedBindings();

    Route::post('{tradeUnitFamily:id}/mass-assign-brand-tags', AssignBrandTagsToTradeUnitFamily::class)->name('mass_assign_brand_tags')->withoutScopedBindings();
});

Route::prefix('customer-comms/{customerComms:id}')->name('customer_comms.')->group(function () {
    Route::patch('update', UpdateCustomerComms::class)->name('update');
});

Route::prefix('prospect/{prospect:id}')->name('prospect.')->group(function () {
    Route::patch('update', UpdateProspect::class)->name('update');
});

Route::patch('prospect-mailshot/{mailshot:id}/recipient-filter', UpdateProspectMailshotRecipientFilter::class)->name('shop.prospect.mailshot.recipient-filter.update')->withoutScopedBindings();
Route::patch('prospect-mailshot/{mailshot:id}', UpdateProspectMailshot::class)->name('shop.prospect.mailshot.update');

Route::post('master-product-category/{masterProductCategory:id}/master-variant', StoreMasterVariant::class)->name('master_variant.store');
Route::patch('master-variant/{masterVariant:id}', UpdateMasterVariant::class)->name('master_variant.update');
Route::patch('master-variant/{masterVariant:id}/reorder-products', UpdateMasterVariantProductOrder::class)->name('master_variant.reorder_products');

Route::patch('variant/{variant:id}', UpdateVariant::class)->name('variant.update');
Route::patch('variant/{variant:id}/reorder-products', UpdateVariantProductOrder::class)->name('variant.reorder_products');

Route::patch('delivery-note-item/{deliveryNoteItem:id}', UpdateDeliveryNoteItem::class)->name('delivery_note_item.update')->middleware([EnsureNotHandledInAurora::class, EnsureDeliveryNoteNotCancelled::class]);
Route::patch('delivery-note-item/{deliveryNoteItem:id}/apply-new-composition', ApplyNewCompositionToDeliveryNoteItem::class)->name('delivery_note_item.apply_new_composition')->middleware([EnsureNotHandledInAurora::class, EnsureDeliveryNoteNotCancelled::class]);
Route::patch('delivery-note-item/{deliveryNoteItem:id}/store-packing', UpdateDeliveryNoteItemPacking::class)->name('delivery_note_item.packing.store')->middleware([EnsureNotHandledInAurora::class, EnsureDeliveryNoteNotCancelled::class]);
Route::delete('delivery-note-item/{deliveryNoteItem:id}/unpack-packing', UpdateDeliveryNoteItemUnpack::class)->name('delivery_note_item.packing.delete')->middleware([EnsureNotHandledInAurora::class, EnsureDeliveryNoteNotCancelled::class]);

Route::name('clocking-machine.')->prefix('clocking-machine')->group(function () {
    Route::post('{clockingMachine}/qr/generate', GenerateClockingMachineQrCode::class)->name('qr.generate');
    Route::post('{clockingMachine}/kiosk-token', SetClockingMachineKioskToken::class)->name('kiosk_token.set');
    Route::post('qr/validate', ValidateClockingMachineQrCode::class)->name('qr.validate');
    Route::patch('clocking/{clocking:id}/notes', UpdateClockingNotes::class)->name('clocking.notes.update');
    Route::delete('clocking/{clocking:id}', DeleteClocking::class)->name('clocking.delete');
});
Route::delete('timesheet/{timesheet:id}', DeleteTimesheet::class)->name('timesheet.delete');
Route::post('timesheet/{timesheet:id}/clocking', StoreManualClocking::class)->name('timesheet.clocking.store');
Route::post('warehouse/{warehouse:id}/team/{employee:id}/clocking', StoreWarehouseTeamClocking::class)->name('warehouse.team.clocking.store')->withoutScopedBindings();
Route::patch('warehouse/{warehouse:id}/team/clocking/{clocking:id}', UpdateWarehouseTeamClocking::class)->name('warehouse.team.clocking.update')->withoutScopedBindings();
Route::delete('warehouse/{warehouse:id}/team/clocking/{clocking:id}', DeleteWarehouseTeamClocking::class)->name('warehouse.team.clocking.delete')->withoutScopedBindings();
Route::patch('time-tracker/{timeTracker:id}/clock-in', ClockInTimeTracker::class)->name('time-tracker.clock-in');
Route::patch('time-tracker/{timeTracker:id}/clock-out', ClockOutTimeTracker::class)->name('time-tracker.clock-out');
Route::delete('time-tracker/{timeTracker:id}', DeleteTimeTracker::class)->name('time-tracker.delete');
Route::patch('trolleys/{trolley:id}', UpdateTrolley::class)->name('trolleys.update');
Route::patch('payment-account-shop/{paymentAccountShop:id}', UpdatePaymentAccountShop::class)->name('payment_account_shop.update');



Route::post('customer-claim/{customerClaim:ulid}/approve', ApproveCustomerClaim::class)->name('customer_claim.approve');
Route::post('customer-claim/{customerClaim:ulid}/reject', RejectCustomerClaim::class)->name('customer_claim.reject');

require __DIR__.'/models/inventory/warehouse.php';
require __DIR__.'/models/goods_in/return.php';
require __DIR__.'/models/goods_in/return_delivery_note.php';
require __DIR__.'/models/goods_in/return_delivery_note_item.php';
require __DIR__.'/models/inventory/location_org_stock.php';
require __DIR__.'/models/inventory/warehouse_area.php';
require __DIR__.'/models/inventory/location.php';
require __DIR__.'/models/reports/epr.php';
require __DIR__.'/models/ordering/order.php';
require __DIR__.'/models/dispatching/delivery_note.php';
require __DIR__.'/models/dispatching/delivery_note_item.php';
require __DIR__.'/models/dispatching/sowing.php';
require __DIR__.'/models/stock/stock.php';
require __DIR__.'/models/accounting/invoice.php';
require __DIR__.'/models/accounting/refund.php';
require __DIR__.'/models/accounting/payment.php';
require __DIR__.'/models/discounts/offer_campaign.php';
require __DIR__.'/models/discounts/offer.php';


require __DIR__.'/models/billables/billables.php';
require __DIR__.'/models/billables/services.php';

require __DIR__.'/models/hr/hr.php';
require __DIR__.'/models/website/webpages.php';
require __DIR__.'/models/supply_chain/agent.php';
require __DIR__.'/models/sys_admin/user.php';
require __DIR__.'/models/fulfilment/fulfilment_customer.php';
require __DIR__.'/models/fulfilment/stored_item_audit.php';
require __DIR__.'/models/fulfilment/stored_item_audit_delta.php';

Route::patch('tariff-code/{tariffCode:id}', UpdateTariffCode::class)->name('tariff_code.update');
