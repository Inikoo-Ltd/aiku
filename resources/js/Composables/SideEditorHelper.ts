
import type { Component } from 'vue'
import ButtonVisibleLoggedIn from '@/Components/CMS/Fields/ButtonVisibleLoggedIn.vue'
import SideEditorInputHTML from '@/Components/CMS/Fields/SideEditorInputHTML.vue'
import Border from '@/Components/CMS/Fields/Border.vue'
import Padding from '@/Components/CMS/Fields/Padding.vue'
import Margin from '@/Components/CMS/Fields/Margin.vue'
import Dimension from '@/Components/CMS/Fields/Dimension.vue'
import Link from '@/Components/CMS/Fields/Link.vue'
import Background from '@/Components/CMS/Fields/Background.vue'
import ButtonProperties from '@/Components/CMS/Fields/ButtonProperties.vue'
import UploadImage from '@/Components/Pure/UploadImage.vue'
import Payments from '@/Components/CMS/Fields/Payment.vue'
import socialMedia from '@/Components/CMS/Fields/SocialMedia.vue'
import AppointmentTypeOrder from '@/Components/CMS/Fields/AppointmentTypeOrder.vue'
import Script from '@/Components/CMS/Fields/Script.vue'
import SelectLayout from '@/Components/CMS/Fields/SelectLayout.vue'
import OverviewForm from '@/Components/CMS/Fields/OverviewForm.vue'
import ArrayPhone from '@/Components/CMS/Fields/ArrayPhone.vue'
import NotFoundComponents from '@/Components/CMS/Webpage/NotFoundComponent.vue'
import Overview from '@/Components/CMS/Fields/Overview.vue'
import TextProperty from '@/Components/Workshop/Properties/TextProperty.vue'
import ImagesArray from '@/Components/CMS/Fields/ImagesArray.vue'
import cardsProperty from '@/Components/CMS/Fields/CardArray.vue'
import InputNumberCss from '@/Components/CMS/Fields/InputNumberCss.vue'
import JustifyContent from '@/Components/CMS/Fields/JustifyContent.vue'
import Shadow from '@/Components/CMS/Fields/Shadow.vue'
import ColumnComponentPicker from '@/Components/CMS/Fields/ColumnComponentPicker.vue'
import Disclosure from '@/Components/CMS/Fields/Disclosure.vue'
import ArrayEdit from '@/Components/CMS/Fields/ArrayEdit/LabelAndOrderArray.vue'
import ArrayEditDrawer from '@/Components/CMS/Fields/ArrayEditDrawer/LabelAndOrderArray.vue'
import fontFamily from "@/Components/Workshop/Properties/TextFontFamily.vue"
import { set } from 'lodash-es'
import PureMultiselect from '@/Components/Pure/PureMultiselect.vue'
import TextHeader from '@/Components/CMS/Fields/TextHeader.vue'
import ColorProperty from '@/Components/Workshop/Properties/ColorProperty.vue'
import TextInputSwitch from '@/Components/CMS/Fields/TextInputSwitch.vue'
import TimelineArray from '@/Components/CMS/Fields/TimelineArray.vue'
import IconPickerBox from '@/Components/CMS/Fields/IconPickerBox.vue'
import PureInputNumber from '@/Components/Pure/PureInputNumber.vue'
import ToggleSwitch from '@/Components/Pure/Toggle.vue';
import MinMaxPrice from '@/Components/Workshop/Properties/MinMaxPrice.vue'
import VideoSettings from '@/Components/Workshop/Properties/VideoSettings.vue'
import SocialVideoSource from '@/Components/Workshop/Properties/SocialVideoSource.vue'
import PureMultiselectInfiniteScroll from '@/Components/Pure/PureMultiselectInfiniteScroll.vue'
import SelectProducts from '@/Components/Workshop/Properties/SelectProducts.vue'
import Countdown from '@/Components/CMS/Fields/Countdown.vue'
import UploadImageCropped from '@/Components/Workshop/Properties/UploadImageCropped.vue'
import ShowBlockInResponsive from '@/Components/CMS/Fields/ShowBlockInResponsive.vue'
import ResponsiveText from '@/Components/CMS/Fields/ResponsiveText.vue'
import SelectButton from '@/Components/Pure/SelectButton.vue'
import InputText from '@/Components/Pure/InputText.vue'
import SelectBanner from '@/Components/CMS/Fields/SelectBanner.vue'
import SelectProductCategory from '@/Components/Workshop/Properties/SelectProductCategory.vue'
import TabsInput from '@/Components/CMS/Fields/TabsInput.vue'
import RelatedProductsBlockSettings from '@/Components/Workshop/Properties/RelatedProductsBlockSettings.vue'

// Field list of SideEditor
export const getComponent = (componentName: string) => {
    const components: Component = {
        'text': InputText, //done
        'editorhtml': SideEditorInputHTML,
        'upload_image': UploadImage, //done
        'payment_templates': Payments, //done
        'socialMedia': socialMedia, //done
        'appointmentTypeOrder': AppointmentTypeOrder,
        "VisibleLoggedIn": ButtonVisibleLoggedIn, //done
        "overview-property" : Overview,
        "textHeader": TextHeader, //done
        "background": Background, // done
        "border": Border, //done
        "padding": Padding, //done
        "margin": Margin, //done
        "dimension": Dimension, //done
        "select" : PureMultiselect, // done
        "cards-property": cardsProperty,
        "button": ButtonProperties, //done
        "link": Link, //done
        "overview_form": OverviewForm,
        "layout_type": SelectLayout,
        "script": Script, //done
        "arrayPhone":ArrayPhone, //done
        "textProperty": TextProperty, //done
        "images-property" : ImagesArray,
        "numberCss" : InputNumberCss, //done
        "justify-content" : JustifyContent, //done
        "shadow" : Shadow, // done
        "color" : ColorProperty, //done
        "column-layout" : ColumnComponentPicker,
        "disclosure" : Disclosure,
        "inputSwitch" : TextInputSwitch,
        "timeline" : TimelineArray,
        "array-data" : ArrayEdit,
        "icon-picker" : IconPickerBox,
        'number' : PureInputNumber,
        'switch' : ToggleSwitch ,
        'fontFamily' : fontFamily,
        'min_max_price' : MinMaxPrice, 
        'video-settings' : VideoSettings,
        'social-video' : SocialVideoSource,
        'selectquery' : PureMultiselectInfiniteScroll,
        'select_product' : SelectProducts,
        'countdown': Countdown,
        "array-data-drawer" : ArrayEditDrawer,
        "image-cropped" : UploadImageCropped,
        'visibility' : ShowBlockInResponsive,
        'text-responsive': ResponsiveText,
        'select-button' : SelectButton,
        'select_banner' : SelectBanner,
        'select_product_category' : SelectProductCategory,
        'tabs' : TabsInput,
        'related-products-block-settings' : RelatedProductsBlockSettings
    }
    return components[componentName] ?? NotFoundComponents
}

export const getFormValue = (data: {}, fieldKeys: string | string[]) => {
    const keys = Array.isArray(fieldKeys) ? fieldKeys : [fieldKeys];
    return keys.reduce((acc, key) => acc && acc[key], data) ?? null;
};

export const setFormValue = (mValue = {} , fieldKeys: string | string[], newVal: any) => {
    const keys = Array.isArray(fieldKeys) ? fieldKeys : [fieldKeys];
    return set(mValue, keys, newVal);
};

export const getFieldKey = (fieldKeys: string | string[] | undefined, fallback: string | number) => {
    if (Array.isArray(fieldKeys)) {
        return fieldKeys.join('-');
    }

    return fieldKeys ?? fallback;
};
