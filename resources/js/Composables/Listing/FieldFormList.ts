import type { Component } from 'vue'
import { defineAsyncComponent } from 'vue'
import Input from '@/Components/Forms/Fields/Input.vue'
import FieldInputNumber from '@/Components/Forms/Fields/FieldInputNumber.vue'
import FieldCompositionUnits from '@/Components/Forms/Fields/FieldCompositionUnits.vue'
import Select from '@/Components/Forms/Fields/Select.vue'
import SelectBillingCycle from '@/Components/Forms/Fields/SelectBillingCycle.vue'
import Phone from '@/Components/Forms/Fields/Phone.vue'
import Date from '@/Components/Forms/Fields/Date.vue'
import DateRadio from '@/Components/Forms/Fields/DateRadio.vue'
import Address from "@/Components/Forms/Fields/Address.vue"
import Radio from '@/Components/Forms/Fields/Radio.vue'
import Country from "@/Components/Forms/Fields/Country.vue"
import Currency from "@/Components/Forms/Fields/Currency.vue"
import InputWithAddOn from '@/Components/Forms/Fields/InputWithAddOn.vue'
import Password from "@/Components/Forms/Fields/Password.vue"
import Toggle from '@/Components/Forms/Fields/Toggle.vue'
import Textarea from "@/Components/Forms/Fields/Textarea.vue"
import TextEditor from "@/Components/Forms/Fields/TextEditor.vue"
import ImageCropSquare from '@/Components/Forms/Fields/ImageCropSquare.vue'
import Avatar from '@/Components/Forms/Fields/Avatar.vue'
import Theme from '@/Components/Forms/Fields/Theme.vue'
import ColorMode from '@/Components/Forms/Fields/ColorMode.vue'
import Checkbox from '@/Components/Forms/Fields/Checkbox.vue'
import AppTheme from '@/Components/Forms/Fields/AppTheme.vue'
import ChatWallpaper from '@/Components/Forms/Fields/ChatWallpaper.vue'
import AlertSounds from '@/Components/Forms/Fields/AlertSounds.vue'
import AlertEvents from '@/Components/Forms/Fields/AlertEvents.vue'
import ChatPush from '@/Components/Forms/Fields/ChatPush.vue'
import OrgThemes from '@/Components/Forms/Fields/OrgThemes.vue'
import OrderAlerts from '@/Components/Forms/Fields/OrderAlerts.vue'
import AlertPopupPreviews from '@/Components/Forms/Fields/AlertPopupPreviews.vue'
import EmailPreview from '@/Components/Forms/Fields/EmailPreview.vue'
import NotificationChannels from '@/Components/Forms/Fields/NotificationChannels.vue'
import Action from '@/Components/Forms/Fields/Action.vue'
import MailboxConnect from '@/Components/Forms/Fields/MailboxConnect.vue'
import AppLogin from '@/Components/Forms/Fields/AppLogin.vue'
import Pin from '@/Components/Forms/Fields/Pin.vue'
import GeneratePassword from '@/Components/Forms/Fields/GeneratePassword.vue'
import TaxNumber from '@/Components/Forms/Fields/TaxNumber.vue'
import EditorHtml from '@/Components/Forms/Fields/EditorHtml.vue'
import EditorV2Field from '@/Components/Forms/Fields/EditorV2Field.vue'
import StructureDataWebsite from '@/Components/Forms/Fields/StructureDataWebsite.vue'
import SelectInfiniteScroll from '@/Components/Forms/Fields/SelectInfiniteScroll.vue'
import ButtonForm from '@/Components/Forms/Fields/ButtonForm.vue'
import cropImageFull from '@/Components/Forms/Fields/CropImageFull.vue'
import FormEditTradeUnit from '@/Components/Forms/Fields/FormEditTradeUnit.vue'
import TagsTradeUnits from '@/Components/Forms/Fields/TagsTradeUnits.vue'
import SelectImproved from '@/Components/Forms/Fields/SelectImproved.vue'
import invoiceSerialReferences from '@/Components/Forms/Fields/invoiceSerialReferences.vue'
import ListSelectorTradeUnit from "@/Components/Forms/Fields/ListSelectorTradeUnit.vue"


const FreeGift = defineAsyncComponent(() => import('@/Components/Forms/Fields/FreeGift.vue'))
const ProductParts = defineAsyncComponent(() => import('@/Components/Forms/Fields/ProductParts.vue'))
const PollTypeSelect = defineAsyncComponent(() => import('@/Components/Forms/Fields/PollTypeSelect.vue'))
const PartnerPrices = defineAsyncComponent(() => import('@/Components/Forms/Fields/PartnerPrices.vue'))
const StockFromOtherWarehouses = defineAsyncComponent(() => import('@/Components/Forms/Fields/StockFromOtherWarehouses.vue'))
const WarehouseRouterRules = defineAsyncComponent(() => import('@/Components/Forms/Fields/WarehouseRouterRules.vue'))
const EmployeeState = defineAsyncComponent(() => import('@/Components/Forms/Fields/Employee/EmployeeState.vue'))
const Language = defineAsyncComponent(() => import("@/Components/Forms/Fields/Language.vue"))
const WebRegistrations = defineAsyncComponent(() => import('@/Components/Forms/Fields/WebRegistrations.vue'))
const Permissions = defineAsyncComponent(() => import("@/Components/Forms/Fields/Permissions.vue"))
const SensitiveInformation = defineAsyncComponent(() => import("@/Components/Forms/Fields/SensitiveInformation.vue"))
const AccessAdministrator = defineAsyncComponent(() => import("@/Components/Forms/Fields/AccessAdministrator.vue"))
const Agreement = defineAsyncComponent(() => import('@/Components/Rental/Agreement.vue'))
const SenderEmail = defineAsyncComponent(() => import('@/Components/Forms/Fields/SenderEmail.vue'))
const CustomerRoles = defineAsyncComponent(() => import('@/Components/Forms/Fields/CustomerRoles.vue'))
const JobPosition = defineAsyncComponent(() => import('@/Components/Forms/Fields/JobPosition.vue'))
const Interest = defineAsyncComponent(() => import('@/Components/Forms/Fields/Interest.vue'))
const EmployeePosition = defineAsyncComponent(() => import('@/Components/Forms/Fields/EmployeePosition.vue'))
const MailshotRecipient = defineAsyncComponent(() => import('@/Components/Forms/Fields/MailshotRecipients.vue'))
const SelectCreate = defineAsyncComponent(() => import('@/Components/Forms/Fields/SelectCreate.vue'))
const DynamicList = defineAsyncComponent(() => import('@/Components/Forms/Fields/DynamicList.vue'))
const TaxPreset = defineAsyncComponent(() => import('@/Components/Forms/Fields/TaxPreset.vue'))
const PricingPolicy = defineAsyncComponent(() => import('@/Components/Forms/Fields/PricingPolicy.vue'))
import ToggleStateWebpage from '@/Components/Forms/Fields/ToggleStateWebpage.vue'
import ToggleStateSystemPage from '@/Components/Forms/Fields/ToggleStateSystemPage.vue'
import DeleteWebpage from '@/Components/Forms/Fields/DeleteWebpage.vue'
import DeleteCustomer from '@/Components/Forms/Fields/DeleteCustomer.vue'
import DeleteStockDelivery from '@/Components/Forms/Fields/DeleteStockDelivery.vue'
import InputTranslation from '@/Components/Forms/Fields/InputTranslation.vue'
import TextEditorTranslation from '@/Components/Forms/Fields/TextEditorTranslation.vue'
import Pricing_zone from '@/Components/Forms/Fields/Pricing_zone.vue'
import PricingZoneMultiShipper from '@/Components/Forms/Fields/PricingZoneMultiShipper.vue'
import PricingZoneMode from '@/Components/Forms/Fields/PricingZoneMode.vue'
import TerritoryZone from '@/Components/Forms/Fields/TerritoryZone.vue'
import SelectPrinter from '@/Components/Forms/Fields/SelectPrinter.vue'
import PreferredShippingModal from '@/Components/Forms/Fields/PreferredShippingModal.vue'
import OrderReleaseCountries from '@/Components/Forms/Fields/OrderReleaseCountries.vue'
import BoxPackingListDestinations from '@/Components/Forms/Fields/BoxPackingListDestinations.vue'
import AgentRecurringInvoicing from '@/Components/Forms/Fields/AgentRecurringInvoicing.vue'
import ListSelectorFrom from '@/Components/Forms/Fields/ListSelectorFrom.vue'
import BrandsTradeUnit from '@/Components/Forms/Fields/BrandsTradeUnit.vue'
import MultiselectTagsInfiniteScroll from '@/Components/Forms/Fields/MultiselectTagsInfiniteScroll.vue'
import LanguageReadiness from '@/Components/Forms/Fields/LanguageReadiness.vue'
import OrderedSelectList from '@/Components/Forms/Fields/OrderedSelectList.vue'
import BarcodeChoice from '@/Components/Forms/Fields/BarcodeChoice.vue'
import InputDimensions from '@/Components/Forms/Fields/InputDimensions.vue'
import WrapperEmailSubscribetion from '@/Components/Forms/Fields/WrapperEmailSubscribetion.vue'
import WrapperWhatsappOptIn from '@/Components/Forms/Fields/WrapperWhatsappOptIn.vue'
import AddressDelivery from '@/Components/Forms/Fields/AddressDelivery.vue'
import TagsCustomer from "@/Components/Forms/Fields/TagsCustomer.vue";
import RetinaTagsCustomer from "@/Components/Forms/Fields/RetinaTagsCustomer.vue";
import FileUpload from '@/Components/Forms/Fields/FileUpload.vue'
import InputJsonByForm from '@/Components/Forms/Fields/InputJsonByForm.vue'
import VariantsField from '@/Components/Forms/Fields/VariantsField.vue'
import VariantOption from '@/Components/Forms/Fields/VariantOption.vue'
import EditOffer from '@/Components/Forms/Fields/EditOffer.vue'
import ToggleState2FA from '@/Components/Forms/Fields/ToggleState2FA.vue'
import PasskeysManager from '@/Components/Forms/Fields/PasskeysManager.vue'
import TintaComputers from '@/Components/Forms/Fields/TintaComputers.vue'
import SlackConnection from '@/Components/Forms/Fields/SlackConnection.vue'
import OfferFields from '@/Components/Forms/Fields/OfferFields.vue'
import InputVolDiscount from '@/Components/Forms/Fields/InputVolDiscount.vue'
import MapPickerField from '@/Components/Forms/Fields/MapPickerField.vue'
import InputWorkingHours from '@/Components/Forms/Fields/InputWorkingHours.vue'
import AppointmentAvailability from '@/Components/Forms/Fields/AppointmentAvailability.vue'
import AppointmentSlot from '@/Components/Forms/Fields/AppointmentSlot.vue'
import AppointmentLocation from '@/Components/Forms/Fields/AppointmentLocation.vue'
import AppointmentStaffSelect from '@/Components/Forms/Fields/AppointmentStaffSelect.vue'
import AppointmentStartTimes from '@/Components/Forms/Fields/AppointmentStartTimes.vue'
import EmployeeWorkingHours from '@/Components/Forms/Fields/EmployeeWorkingHours.vue'
import InputWithWarning from '@/Components/Forms/Fields/InputWithWarning.vue'
import Ratio from '@/Components/Forms/Fields/Ratio.vue'
import EmergencyContact from '@/Components/Forms/Fields/EmergencyContact.vue'
import WebsiteReview from '@/Components/Forms/Fields/WebsiteReview.vue'
import InputTranslationWithOptionLanguages from '@/Components/Forms/Fields/InputTranslationWithOptionLanguages.vue'
import WebsiteTranslations from '@/Components/Forms/Fields/WebsiteTranslations.vue'
import ClockingMachineQrExpiry from '@/Components/Forms/Fields/ClockingMachineQrExpiry.vue'
import ReviewRatingLabels from '@/Components/Forms/Fields/ReviewRatingLabels.vue'
import VariantOptionTranslations from '@/Components/Forms/Fields/VariantOptionTranslations.vue'
import ReviewPublishing from '@/Components/Forms/Fields/ReviewPublishing.vue'
import ReviewVisibility from '@/Components/Forms/Fields/ReviewVisibility.vue'
import ReviewValidationScope from '@/Components/Forms/Fields/ReviewValidationScope.vue'
import InputFaqMaster from '@/Components/Forms/Fields/InputFaqMaster.vue'
import InputFaqShop from '@/Components/Forms/Fields/InputFaqShop.vue'
import TagsInput from '@/Components/Forms/Fields/TagsInput.vue'
import BannedCountries from '@/Components/Forms/Fields/BannedCountries.vue'
import FieldGroup from '@/Components/Forms/Fields/FieldGroup.vue'
import MultiplePriceCurrency from '@/Components/Forms/Fields/MultiplePriceCurrency.vue'
import MasterShopPriceExchanges from '@/Components/Forms/Fields/MasterShopPriceExchanges.vue'
import ContactOptionsPanel from '@/Components/Forms/Fields/ContactOptionPanel.vue'
import WhatsappPhoneStatus from '@/Components/Forms/Fields/WhatsappPhoneStatus.vue'
import IngredientsField from '@/Components/Forms/Fields/IngredientsField.vue'
import TradeUnitsForStock from '@/Components/Forms/Fields/TradeUnitsForStock.vue'
import FamilyCustomize from '@/Components/Forms/Fields/FamilyCustomize.vue'
import FamilyStorageConditions from '@/Components/Forms/Fields/FamilyStorageConditions.vue'
import ProductDevelopmentKind from '@/Components/Forms/Fields/ProductDevelopmentKind.vue'
import ProductDevelopmentCancel from '@/Components/Forms/Fields/ProductDevelopmentCancel.vue'
import FactoryHolidays from '@/Components/Forms/Fields/FactoryHolidays.vue'
import CategoryComparison from '@/Components/Forms/Fields/CategoryComparison.vue'

export const componentsList: { [key: string]: Component } = {
    'image_crop_square': ImageCropSquare,
    'input': Input,
    'input_with_warning': InputWithWarning,
    'input_number': FieldInputNumber,
    'composition_units': FieldCompositionUnits,
    'inputWithAddOn': InputWithAddOn,
    'phone': Phone,
    'date': Date,
    'date_radio': DateRadio,
    'select': Select,
    'address': Address,
    'delivery_address': AddressDelivery,
    'radio': Radio,
    'country': Country,
    'currency': Currency,
    'password': GeneratePassword,
    'purePassword': Password,
    'customerRoles': CustomerRoles,
    'textarea': Textarea,
    'textEditor': TextEditor,
    'pricing_policy': PricingPolicy,
    'toggle': Toggle,
    'toggle2fa': ToggleState2FA,
    'passkeys': PasskeysManager,
    'slack_connection': SlackConnection,
    'jobPosition': JobPosition,
    'senderEmail': SenderEmail,
    'employeePosition': EmployeePosition,
    'interest': Interest,
    'rental': Agreement,
    'webRegistrations': WebRegistrations,
    'mailshotRecipient': MailshotRecipient,
    'select_billing_cycle': SelectBillingCycle,
    'select_printer': SelectPrinter,
    'tinta_computers': TintaComputers,
    'preferred_shipping': PreferredShippingModal,
    'order_release': OrderReleaseCountries,
    'box_packing_list_destinations': BoxPackingListDestinations,
    'agent_recurring_invoicing': AgentRecurringInvoicing,

    'action': Action,
    'mailbox_connect': MailboxConnect,
    'theme': Theme,
    'colorMode': ColorMode,
    'avatar': Avatar,
    'language': Language,
    'permissions': Permissions,
    'sensitiveInformation': SensitiveInformation,
    'accessAdministrator': AccessAdministrator,
    'checkbox': Checkbox,
    'app_login': AppLogin,
    'app_theme': AppTheme,
    'chat_wallpaper': ChatWallpaper,
    'alert_sounds': AlertSounds,
    'alert_events': AlertEvents,
    'chat_push': ChatPush,
    'org_themes': OrgThemes,
    'order_alerts': OrderAlerts,
    'alert_popup_previews': AlertPopupPreviews,
    'email_preview': EmailPreview,
    'notification_channels': NotificationChannels,
    'product_parts': ProductParts,
    'employeeState': EmployeeState,
    'pin': Pin,
    'tax_number': TaxNumber,
    'editor': EditorHtml,
    'editor_v2': EditorV2Field,
    'structure_data_website': StructureDataWebsite,
    'poll_type_select': PollTypeSelect,
    'toggle_state_webpage': ToggleStateWebpage,
    'toggle_state_system_page': ToggleStateSystemPage,
    'delete_webpage': DeleteWebpage,
    'delete_customer': DeleteCustomer,
    'delete_stock_delivery': DeleteStockDelivery,
    'button': ButtonForm,
    'input_translation': InputTranslation,
    'select_infinite': SelectInfiniteScroll,
    'ingredients': IngredientsField,
    'family_customize': FamilyCustomize,
    'family_storage_conditions': FamilyStorageConditions,
    'product_development_kind': ProductDevelopmentKind,
    'product_development_cancel': ProductDevelopmentCancel,
    'factory_holidays': FactoryHolidays,
    'textEditor_translation': TextEditorTranslation,
    'pricing_zone': Pricing_zone,
    'pricing_zone_multi_shipper': PricingZoneMultiShipper,
    'pricing_zone_mode': PricingZoneMode,
    'territory_zone': TerritoryZone,
    'crop-image-full': cropImageFull,
    'list-selector': ListSelectorFrom,
    'edit-trade-unit-shop': FormEditTradeUnit,
    'tags-trade-unit': TagsTradeUnits,
    'select-improved': SelectImproved,
    'brands-trade-unit': BrandsTradeUnit,
    'multiselect-tags': MultiselectTagsInfiniteScroll,
    'language_readiness': LanguageReadiness,
    'ordered-select-list': OrderedSelectList,
    'input-dimension': InputDimensions,
    'invoice_serial_references': invoiceSerialReferences,
    'tags-customer': TagsCustomer,
    'retina-tags-customer': RetinaTagsCustomer,
    'email_subscriptions': WrapperEmailSubscribetion,
    'whatsapp_optin': WrapperWhatsappOptIn,
    'set_json_by_form': InputJsonByForm,
    'list-selector-trade-unit': ListSelectorTradeUnit,
    'trade-units-for-stock': TradeUnitsForStock,
    'file_upload': FileUpload,
    'input-variant' : VariantsField,
    'variant_field' : VariantOption,
    'editOffer' : EditOffer,
    'offer_fields'  : OfferFields,
    'vol_discount' : InputVolDiscount,
    'map-picker' : MapPickerField,
    'working-hours' : InputWorkingHours,
    'appointment_availability': AppointmentAvailability,
    'appointment_slot': AppointmentSlot,
    'appointment_location': AppointmentLocation,
    'appointment_staff': AppointmentStaffSelect,
    'appointment_start_times': AppointmentStartTimes,
    'employee-working-hours' : EmployeeWorkingHours,
    'ratio' : Ratio,
    'free_gift': FreeGift,
    'emergency_contact' : EmergencyContact,
    'website_reviews' : WebsiteReview,
    'review_rating_labels': ReviewRatingLabels,
    'variant_option_translations': VariantOptionTranslations,
    'review_publishing': ReviewPublishing,
    'review_visibility': ReviewVisibility,
    'review_validation_scope': ReviewValidationScope,
    'input_translation_use_option' : InputTranslationWithOptionLanguages,
    'website_translations': WebsiteTranslations,
    'clocking_machine_qr_expiry': ClockingMachineQrExpiry,
    'select_create': SelectCreate,
    'dynamic_list': DynamicList,
    'tax_preset': TaxPreset,
    'faq-master' : InputFaqMaster,
    'faq-shop' : InputFaqShop,
    'tags': TagsInput,
    'banned-countries': BannedCountries,
	field_group: FieldGroup,
    'multiple_price_currency' : MultiplePriceCurrency,
    'partner_prices' : PartnerPrices,
    'stock_from_other_warehouses': StockFromOtherWarehouses,
    'warehouse_router_rules': WarehouseRouterRules,
    'master_shop_price_exchanges' : MasterShopPriceExchanges,
    'contact_options_panel' : ContactOptionsPanel,
    'whatsapp_phone_status' : WhatsappPhoneStatus,
    'category-comparison' : CategoryComparison,
    'barcode_choice' : BarcodeChoice
}

export const getComponent = (componentName: string) => {
    return componentsList[componentName]
}
