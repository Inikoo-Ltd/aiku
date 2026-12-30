<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, nextTick, watch, computed } from "vue"
import { useEditor, EditorContent, isNodeSelection } from '@tiptap/vue-3'
import { BubbleMenu } from '@tiptap/vue-3/menus'
import Select from '@/Components/Pure/Select.vue'
import { fontsForCurrentShop } from '@/Composables/useFont'
import FontNotFor from "@/Components/Workshop/Properties/FontNotFor.vue"

import TiptapToolbarButton from "@/Components/Forms/Fields/BubleTextEditor/TiptapToolbarButton.vue"
import TiptapToolbarGroup from "@/Components/Forms/Fields/BubleTextEditor/TiptapToolbarGroup.vue"
import TiptapToolbarDropdown from "@/Components/Forms/Fields/BubleTextEditor/TiptapToolbarDropdown.vue"
import Paragraph from "@tiptap/extension-paragraph"
import Document from "@tiptap/extension-document"
import Text from "@tiptap/extension-text"
import Heading from "@tiptap/extension-heading"
import Bold from "@tiptap/extension-bold"
import Italic from "@tiptap/extension-italic"
import Underline from "@tiptap/extension-underline"
import Strike from "@tiptap/extension-strike"
import { ListItem, BulletList, OrderedList } from "@tiptap/extension-list"
import TextAlign from '@tiptap/extension-text-align'
import { Blockquote } from "@tiptap/extension-blockquote"
import { HardBreak } from "@tiptap/extension-hard-break"
import { CharacterCount, Dropcursor, Gapcursor, Placeholder, UndoRedo } from "@tiptap/extensions"
import { Youtube } from "@tiptap/extension-youtube"
import { HorizontalRule } from "@tiptap/extension-horizontal-rule"
import { Table, TableHeader, TableRow, TableCell } from "@tiptap/extension-table"
import { TextStyle, Color, FontFamily, FontSize } from '@tiptap/extension-text-style'
import { formattedClipboardContent, stripPastedFormatting } from './pastedHtml'
import customLink from '@/Components/Forms/Fields/BubleTextEditor/CustomLink/CustomLinkExtension.js'
import Highlight from '@tiptap/extension-highlight'
import UtilsColorPicker from '@/Components/Utils/ColorPicker.vue'
import EditorColorPicker from '@/Components/Forms/Fields/BubleTextEditor/EditorColorPicker.vue'
import {CustomImage} from './CustomResizeImage/CustomImageSetting'
import { IMAGE_WIDTH_PRESETS, ImageAlignment, imageWidthPercent, toImageWidth } from './CustomResizeImage/imageLayout'
import Link from "@tiptap/extension-link"
import Iframe from "@/Components/Forms/Fields/BubleTextEditor/Iframe/IframeExtension.js"
import { CtaButton, CTA_BUTTON_NODE } from "@/Components/Forms/Fields/BubleTextEditor/CtaButton/CtaButtonExtension"
import TiptapCtaButtonDialog from "@/Components/Forms/Fields/BubleTextEditor/CtaButton/TiptapCtaButtonDialog.vue"
import { type CtaButtonAlignment, type CtaButtonAttributes, defaultCtaButtonAttributes } from "@/Components/Forms/Fields/BubleTextEditor/CtaButton/ctaButtonLayout"
import { ScriptBlock, SCRIPT_BLOCK_NODE } from "@/Components/Forms/Fields/BubleTextEditor/ScriptBlock/ScriptBlockExtension"
import TiptapScriptBlockDialog from "@/Components/Forms/Fields/BubleTextEditor/ScriptBlock/TiptapScriptBlockDialog.vue"
import { ProductCarousel, PRODUCT_CAROUSEL_NODE, type ProductCarouselAttributes, defaultProductCarouselAttributes } from "@/Components/Forms/Fields/BubleTextEditor/ProductCarousel/ProductCarouselExtension"
import TiptapProductCarouselDialog from "@/Components/Forms/Fields/BubleTextEditor/ProductCarousel/TiptapProductCarouselDialog.vue"
import ProductCarouselNodeView from "@/Components/Forms/Fields/BubleTextEditor/ProductCarousel/ProductCarouselNodeView.vue"
import type { ProductCarouselRoutes } from "@/Components/Forms/Fields/BubleTextEditor/ProductCarousel/productCarouselAttributes"
import { DEFAULT_EDITOR_TOOLS, fontSizeInPixels } from "@/Components/Forms/Fields/BubleTextEditor/editorTools"

import {
    faUndo,
    faRedo,
    faQuoteLeft,
    faBold,
    faH1,
    faH2,
    faH3,
    faItalic,
    faLink,
    faUnderline,
    faStrikethrough,
    faImage,
    faMinus,
    faList,
    faListOl,
    faAlignLeft,
    faAlignCenter,
    faAlignRight,
    faFileVideo,
    faPaintBrushAlt,
    faTextSize,
} from "@far"
import { faTable, faPalette, faUnlink, faTimes, faEllipsisH, faChevronDown, faFont, faHeading, faBracketsCurly, faSlidersH, faExchange, faTrashAlt, faHandPointer, faPaste, faCode, faBoxes } from "@fal"
import { faEraser, faTint, faTable as fasTable, } from "@fas"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"

import TiptapLinkCustomDialog from "@/Components/Forms/Fields/BubleTextEditor/TiptapCustomLinkDialog.vue"
import TiptapLinkDialog from "@/Components/Forms/Fields/BubleTextEditor/TiptapLinkDialog.vue"
import type { LinkDialogValue, ReadyMadeLink } from "@/Components/Forms/Fields/BubleTextEditor/linkHref"
import TiptapVideoDialog from "@/Components/Forms/Fields/BubleTextEditor/TiptapVideoDialog.vue"
import TiptapTableDialog from "@/Components/Forms/Fields/BubleTextEditor/TiptapTableDialog.vue"
import TiptapImageDialog from "@/Components/Forms/Fields/BubleTextEditor/TiptapImageDialog.vue"
import TiptapImageSettingsDialog from "@/Components/Forms/Fields/BubleTextEditor/TiptapImageSettingsDialog.vue"
import TiptapVariableDialog from "@/Components/Forms/Fields/BubleTextEditor/TiptapVariableDialog.vue"
import { Plugin } from "@tiptap/pm/state"
import Variabel from "./Variables/Variables"
import suggestion from './Variables/suggestion'
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"
import { irisVariable } from "@/Composables/variableList"
import { uniqueId } from "lodash-es"
import { ulid } from "ulid"

const fontFamilies = computed(() => fontsForCurrentShop())


const props = withDefaults(defineProps<{
    modelValue: string | null,
    toggle?: string[],
    type?: string,
    editable?: boolean
    placeholder?: any | String
    uploadImageRoute?: routeType
    routeGetInternalLink?: routeType
    productCarouselRoutes?: ProductCarouselRoutes
    mergeTags?: Array<{ name: string, value: string }>
    linkUnderline?: boolean
    readyMadeLinks?: ReadyMadeLink[]
    stripPastedStyles?: boolean
}>(), {
    editable: true,
    type: 'Bubble',
    toggle: () => [...DEFAULT_EDITOR_TOOLS]
})

const emits = defineEmits<{
    (e: 'update:modelValue', value: string): void
    (e: 'onEditClick', value: any): void
    (e: 'focus'): void
    (e: 'blur'): void
}>()

const showDialog = ref(false)
const contentResult = ref<string>()
const currentLinkInDialog = ref<string | undefined>()
const currentLinkUnderlineInDialog = ref<boolean | undefined>()
const currentLinkTextInDialog = ref<string>('')
const currentLinkTitleInDialog = ref<string | null>(null)
const currentLinkTargetInDialog = ref<string | null>(null)
const linkRangeInDialog = ref<{ from: number, to: number } | null>(null)
const showLinkDialogCustom = ref<boolean>()
const showAddYoutubeDialog = ref<boolean>(false)
const showAddTableDialog = ref<boolean>(false)
const showAddImageDialog = ref<boolean>(false)
const showImageSettingsDialog = ref<boolean>(false)
const imageInSettingsDialog = ref<{ position: number, attributes: Record<string, any> } | null>(null)
const positionOfImageToReplace = ref<number | null>(null)
const showCtaButtonDialog = ref<boolean>(false)
const ctaButtonInDialog = ref<{ position: number | null, attributes: CtaButtonAttributes } | null>(null)
const showScriptBlockDialog = ref<boolean>(false)
const scriptBlockInDialog = ref<{ position: number | null, html: string } | null>(null)
const showProductCarouselDialog = ref<boolean>(false)
const productCarouselInDialog = ref<{ position: number | null, attributes: ProductCarouselAttributes } | null>(null)
const showAddVariableDialog = ref<boolean>(false)
const showMergeTagDialog = ref<boolean>(false)
const showLinkDialog = ref<boolean>()
const bubbleMenuOptions = {
    placement: 'bottom',
    strategy: 'fixed',
    offset: 8,
    flip: { padding: 8 },
    shift: { padding: 8 },
} as const
const appendBubbleMenuToBody = () => document.body
const key = ref(ulid())
const isPickingColor = ref(false)
const colorSelection = ref<{ from: number; to: number } | null>(null)
const pickedTextColor = ref<string | null>(null)
const pickedHighlightColor = ref<string | null>(null)
const openColorPickers = ref(0)
const editorInstance = useEditor({
    content: props.modelValue,
    editable: props.editable,
    onFocus: () => {
        if (isPickingColor.value) return

        emits('focus')
    },
    onBlur: () => {
        if (isPickingColor.value) return

        emits('blur')
    },
    editorProps: {
        attributes: {
            class: "editor-class",
        },
        transformPastedHTML: (html: string) => props.stripPastedStyles ? stripPastedFormatting(html) : html,
    },
    extensions: [
        Paragraph,
        Document,
        Text,
        CustomImage,
        UndoRedo,
        Placeholder.configure({
            placeholder: props.placeholder || "Start typing...",
        }),
        FontFamily.configure({
            types: ['textStyle'],
        }),
        Link.extend({
            addAttributes() {
                return {
                    ...this.parent?.(),
                    title: {
                        default: null,
                        parseHTML: (element: HTMLElement) => element.getAttribute('title'),
                        renderHTML: (attributes: Record<string, any>) => attributes.title ? { title: attributes.title } : {},
                    },
                    underline: {
                        default: null,
                        parseHTML: (element: HTMLElement) => {
                            const decoration = element.style.textDecorationLine || element.style.textDecoration
                            if (decoration.includes('underline')) {
                                return true
                            }

                            return decoration.includes('none') ? false : null
                        },
                        renderHTML: (attributes: Record<string, any>) =>
                            typeof attributes.underline === 'boolean'
                                ? { style: `text-decoration:${attributes.underline ? 'underline' : 'none'}` }
                                : {},
                    },
                }
            },
        }).configure({
            openOnClick: false
        }),
        customLink.extend({
            addProseMirrorPlugins() {
                return [
                    new Plugin({
                        props: {
                            handleClick(view, pos, event) {
                                const linkMark = view.state.schema.marks.link
                                const { tr } = view.state
                                const attrs = tr.doc
                                    .nodeAt(pos)
                                    ?.marks.find((mark) => mark.type === linkMark)?.attrs

                                return false
                            },
                        },
                    }),
                ]
            },
        }),
        Heading.configure({
            levels: [1, 2, 3],
        }),
        Bold,
        TextAlign.configure({
            types: ['heading', 'paragraph'],
        }),
        Italic,
        Underline,
        Strike,
        ListItem,
        BulletList,
        OrderedList,
        HardBreak.extend({
            addKeyboardShortcuts() {
                return {
                    'Mod-Enter': () => this.editor.commands.setHardBreak(),
                    'Shift-Enter': () => this.editor.commands.setHardBreak(),
                };
            },
        }),
        Blockquote,
        CharacterCount,
        Iframe,
        CtaButton.configure({
            onEdit: (position: number) => openCtaButtonDialog(position),
        }),
        ScriptBlock.configure({
            onEdit: (position: number) => openScriptBlockDialog(position),
            title: `</> ${ctrans("Script")} · ${ctrans("runs on the website, double click to edit")}`,
            emptyText: ctrans("Empty script"),
        }),
        ProductCarousel.configure({
            onEdit: (position: number) => openProductCarouselDialog(position),
            title: `${ctrans("Product carousel")} · ${ctrans("double click to edit")}`,
            nodeView: ProductCarouselNodeView,
            previewRoute: () => props.productCarouselRoutes?.previewProducts,
        }),
        Youtube,
        Highlight.configure({
            multicolor: true
        }),
        Dropcursor.configure({
            width: 2,
            color: "var(--app-accent)",
        }),
        HorizontalRule,
        Table.configure({
            resizable: false,
            allowTableNodeSelection: true,
        }).extend({
            addAttributes() {
                return {
                    // extend the existing attributes …
                    ...this.parent?.(),

                    // and add a new one …
                    backgroundColor: {
                        default: null,
                        parseHTML: element => element.getAttribute('data-background-color'),
                        renderHTML: attributes => {
                            return {
                                'data-background-color': attributes.backgroundColor,
                                style: `background-color: ${attributes.backgroundColor}`,
                            }
                        },
                    },
                    borderColor: {
                        default: undefined,
                        parseHTML: element => element.getAttribute('data-border-color'),
                        renderHTML: attributes => {
                            return {
                                'data-border-color': attributes.borderColor,
                                style: `border-color: ${attributes.borderColor}`,
                            }
                        },
                    },
                    borderWidth: {
                        default: undefined,
                        parseHTML: element => element.getAttribute('data-border-width'),
                        renderHTML: attributes => {
                            return {
                                'data-border-width': attributes.borderWidth,
                                style: `border-width: ${attributes.borderWidth}`,
                            }
                        },
                    },
                }
            },
        }),
        TableRow,
        TableHeader.extend({
            addAttributes() {
                return {
                    ...this.parent?.(),
                    backgroundColor: {
                        default: null,
                        parseHTML: element => element.getAttribute('data-background-color'),
                        renderHTML: attributes => {
                            return {
                                'data-background-color': attributes.backgroundColor,
                                style: `background-color: ${attributes.backgroundColor}`,
                            }
                        },
                    },
                    borderColor: {
                        default: undefined,
                        parseHTML: element => element.getAttribute('data-border-color'),
                        renderHTML: attributes => {
                            return {
                                'data-border-color': attributes.borderColor,
                                style: `border-color: ${attributes.borderColor}`,
                            }
                        },
                    },
                    borderWidth: {
                        default: undefined,
                        parseHTML: element => element.getAttribute('data-border-width'),
                        renderHTML: attributes => {
                            return {
                                'data-border-width': attributes.borderWidth,
                                style: `border-width: ${attributes.borderWidth}`,
                            }
                        },
                    },
                }
            },
        }),
        TableCell.extend({
            addAttributes() {
                return {
                    ...this.parent?.(),
                    backgroundColor: {
                        default: null,
                        parseHTML: element => element.getAttribute('data-background-color'),
                        renderHTML: attributes => {
                            return {
                                'data-background-color': attributes.backgroundColor,
                                style: `background-color: ${attributes.backgroundColor}`,
                            }
                        },
                    },
                    borderColor: {
                        default: undefined,
                        parseHTML: element => element.getAttribute('data-border-color'),
                        renderHTML: attributes => {
                            return {
                                'data-border-color': attributes.borderColor,
                                style: `border-color: ${attributes.borderColor}`,
                            }
                        },
                    },
                    borderWidth: {
                        default: undefined,
                        parseHTML: element => element.getAttribute('data-border-width'),
                        renderHTML: attributes => {
                            return {
                                'data-border-width': attributes.borderWidth,
                                style: `border-width: ${attributes.borderWidth}`,
                            }
                        },
                    },
                }
            },
        }),
        Gapcursor,
        TextStyle,
        FontSize.configure({
            types: ['textStyle'],
        }),
        Color.configure({
            types: ['textStyle'],
        }),
        Variabel.configure({
            HTMLAttributes: {
                class: 'mention',
            },
            suggestion,
        }),
    ],
    onUpdate: ({ editor }) => {
        contentResult.value = editor.getHTML()
        emits('update:modelValue', editor.getHTML())
    },
})

const pasteWithFormattingError = ref<string | null>(null)

const pasteWithFormatting = async () => {
    pasteWithFormattingError.value = null
    try {
        const html = await formattedClipboardContent(await navigator.clipboard.read())
        const content = html ?? await navigator.clipboard.readText()
        if (content) {
            editorInstance.value?.chain().focus().insertContent(content).run()
        }
    } catch {
        pasteWithFormattingError.value = ctrans('The browser did not allow reading the clipboard. Allow clipboard access for this site, or paste with Ctrl+V to paste without formatting.')
    }
}

const keyLinkCustomDialog = ref(uniqueId('link-custom-dialog-'))
function openLinkDialogCustom() {
    const attrs = editorInstance.value?.getAttributes("link")
    currentLinkInDialog.value = attrs;
    showLinkDialogCustom.value = true;
    showDialog.value = true;
    keyLinkCustomDialog.value=uniqueId()
}

function updateLinkCustom(value) {
    if (value.href) {
        const attrs = {
            type: value.type,
            workshop: value.workshop,
            id: value.type === 'internal' ? value.id : null,
            href: value.href,
            target: value.target ? value.target : '_self',
            rel: value.rel
        };
        editorInstance.value?.chain().focus().extendMarkRange("link").setCustomLink(attrs).run();
    }
}


function openLinkDialog() {
    const editor = editorInstance.value
    if (editor?.isActive("link")) {
        editor.chain().extendMarkRange("link").run()
    }
    const linkAttributes = editor?.getAttributes("link") ?? {}
    const selection = editor?.state.selection
    linkRangeInDialog.value = !selection ? null : selection.empty ? getWordRangeAtCursor() : { from: selection.from, to: selection.to }
    currentLinkInDialog.value = linkAttributes.href
    currentLinkTextInDialog.value = editor && linkRangeInDialog.value ? editor.state.doc.textBetween(linkRangeInDialog.value.from, linkRangeInDialog.value.to, ' ') : ''
    currentLinkTitleInDialog.value = linkAttributes.title ?? null
    currentLinkTargetInDialog.value = linkAttributes.target ?? null
    currentLinkUnderlineInDialog.value = typeof linkAttributes.underline === 'boolean' ? linkAttributes.underline : props.linkUnderline
    showLinkDialog.value = true
    showDialog.value = true;
}

function updateLink(link: LinkDialogValue) {
    const editor = editorInstance.value
    if (!editor || !link.href) {
        return
    }

    const linkAttributes = {
        href: link.href,
        target: link.target,
        title: link.title.trim() || null,
        ...(typeof link.underline === 'boolean' ? { underline: link.underline } : {}),
    } as { href: string }
    const text = link.text.trim() ? link.text : ''
    const range = linkRangeInDialog.value

    if (range) {
        const currentText = editor.state.doc.textBetween(range.from, range.to, ' ')
        if (!text || text === currentText) {
            editor.chain().focus().setTextSelection(range).setLink(linkAttributes).run()
            return
        }
        editor.chain().focus().insertContentAt(range, { type: "text", text, marks: [{ type: "link", attrs: linkAttributes }] }).run()
        return
    }

    editor
        .chain()
        .focus()
        .insertContent({ type: "text", text: text || link.href, marks: [{ type: "link", attrs: linkAttributes }] })
        .run()
}

function getWordRangeAtCursor(): { from: number, to: number } | null {
    const selectionStart = editorInstance.value?.state.selection.$from
    if (!selectionStart || !selectionStart.parent.isTextblock) {
        return null
    }

    const leafPlaceholder = " "
    const blockText = selectionStart.parent.textBetween(0, selectionStart.parent.content.size, undefined, leafPlaceholder)
    const isWordCharacter = (index: number): boolean => index >= 0 && index < blockText.length && /\S/.test(blockText[index])

    let wordStart = selectionStart.parentOffset
    let wordEnd = selectionStart.parentOffset
    while (isWordCharacter(wordStart - 1)) {
        wordStart -= 1
    }
    while (isWordCharacter(wordEnd)) {
        wordEnd += 1
    }

    if (wordStart === wordEnd) {
        return null
    }

    return { from: selectionStart.start() + wordStart, to: selectionStart.start() + wordEnd }
}


function insertImage(url: string, alt?: string) {
    if (positionOfImageToReplace.value !== null) {
        const replacedImage = editorInstance.value?.state.doc.nodeAt(positionOfImageToReplace.value)
        updateImage(positionOfImageToReplace.value, { src: url, alt: alt || replacedImage?.attrs.alt })
        return
    }

    editorInstance.value?.chain().focus().setImage({ src: url, alt: alt || "image" }).run()
}

function selectedImage(): { position: number, attributes: Record<string, any> } | null {
    const selection = editorInstance.value?.state.selection
    if (!selection || !isNodeSelection(selection) || selection.node.type.name !== 'image') {
        return null
    }

    return { position: selection.from, attributes: selection.node.attrs }
}

function updateImage(position: number, attributes: Record<string, any>) {
    const editor = editorInstance.value
    const image = editor?.state.doc.nodeAt(position)
    if (!editor || image?.type.name !== 'image') {
        return
    }

    editor
        .chain()
        .focus()
        .command(({ tr }) => {
            tr.setNodeMarkup(position, undefined, { ...image.attrs, ...attributes })
            return true
        })
        .setNodeSelection(position)
        .run()
}

function updateSelectedImage(attributes: Record<string, any>) {
    const image = selectedImage()
    if (image) {
        updateImage(image.position, attributes)
    }
}

function openImageSettingsDialog() {
    imageInSettingsDialog.value = selectedImage()
    if (!imageInSettingsDialog.value) {
        return
    }

    showImageSettingsDialog.value = true
    showDialog.value = true
}

function closeImageSettingsDialog() {
    showImageSettingsDialog.value = false
    showDialog.value = false
    imageInSettingsDialog.value = null
}

function saveImageSettings(settings: { alt: string, width: string, float: ImageAlignment }) {
    if (imageInSettingsDialog.value) {
        updateImage(imageInSettingsDialog.value.position, settings)
    }
}

function selectedCtaButton(): { position: number, attributes: CtaButtonAttributes } | null {
    const selection = editorInstance.value?.state.selection
    if (!selection || !isNodeSelection(selection) || selection.node.type.name !== CTA_BUTTON_NODE) {
        return null
    }

    return { position: selection.from, attributes: selection.node.attrs as CtaButtonAttributes }
}

function openCtaButtonDialog(position: number | null = null) {
    const button = position === null ? null : editorInstance.value?.state.doc.nodeAt(position)
    ctaButtonInDialog.value = button?.type.name === CTA_BUTTON_NODE
        ? { position, attributes: button.attrs as CtaButtonAttributes }
        : { position: null, attributes: defaultCtaButtonAttributes() }
    showCtaButtonDialog.value = true
    showDialog.value = true
}

function closeCtaButtonDialog() {
    showCtaButtonDialog.value = false
    showDialog.value = false
    ctaButtonInDialog.value = null
}

function updateCtaButton(position: number, attributes: Partial<CtaButtonAttributes>) {
    const editor = editorInstance.value
    const button = editor?.state.doc.nodeAt(position)
    if (!editor || button?.type.name !== CTA_BUTTON_NODE) {
        return
    }

    editor
        .chain()
        .focus()
        .command(({ tr }) => {
            tr.setNodeMarkup(position, undefined, { ...button.attrs, ...attributes })
            return true
        })
        .setNodeSelection(position)
        .run()
}

function saveCtaButton(attributes: CtaButtonAttributes) {
    const position = ctaButtonInDialog.value?.position ?? null
    if (position === null) {
        editorInstance.value?.chain().focus().insertCtaButton(attributes).run()
        return
    }

    updateCtaButton(position, attributes)
}

function alignSelectedCtaButton(alignment: CtaButtonAlignment) {
    const button = selectedCtaButton()
    if (button) {
        updateCtaButton(button.position, { alignment })
    }
}

const selectedCtaButtonAttributes = computed(() =>
    editorInstance.value?.isActive(CTA_BUTTON_NODE) ? editorInstance.value.getAttributes(CTA_BUTTON_NODE) as CtaButtonAttributes : null
)

function openScriptBlockDialog(position: number | null = null) {
    const scriptBlock = position === null ? null : editorInstance.value?.state.doc.nodeAt(position)
    scriptBlockInDialog.value = scriptBlock?.type.name === SCRIPT_BLOCK_NODE
        ? { position, html: scriptBlock.attrs.html ?? "" }
        : { position: null, html: "" }
    showScriptBlockDialog.value = true
    showDialog.value = true
}

function closeScriptBlockDialog() {
    showScriptBlockDialog.value = false
    showDialog.value = false
    scriptBlockInDialog.value = null
}

function saveScriptBlock(html: string) {
    const editor = editorInstance.value
    const position = scriptBlockInDialog.value?.position ?? null
    if (!editor) {
        return
    }
    if (position === null) {
        editor.chain().focus().insertScriptBlock(html).run()
        return
    }
    const scriptBlock = editor.state.doc.nodeAt(position)
    if (scriptBlock?.type.name !== SCRIPT_BLOCK_NODE) {
        return
    }
    editor
        .chain()
        .focus()
        .command(({ tr }) => {
            tr.setNodeMarkup(position, undefined, { ...scriptBlock.attrs, html })
            return true
        })
        .setNodeSelection(position)
        .run()
}

const isScriptBlockSelected = computed(() => !!editorInstance.value?.isActive(SCRIPT_BLOCK_NODE))

function openProductCarouselDialog(position: number | null = null) {
    const carousel = position === null ? null : editorInstance.value?.state.doc.nodeAt(position)
    productCarouselInDialog.value = carousel?.type.name === PRODUCT_CAROUSEL_NODE
        ? { position, attributes: { ...carousel.attrs } as ProductCarouselAttributes }
        : { position: null, attributes: defaultProductCarouselAttributes() }
    showProductCarouselDialog.value = true
    showDialog.value = true
}

function closeProductCarouselDialog() {
    showProductCarouselDialog.value = false
    showDialog.value = false
    productCarouselInDialog.value = null
}

function saveProductCarousel(attributes: ProductCarouselAttributes) {
    const editor = editorInstance.value
    const position = productCarouselInDialog.value?.position ?? null
    if (!editor) {
        return
    }
    if (position === null) {
        editor.chain().focus().insertProductCarousel(attributes).run()
        return
    }
    const carousel = editor.state.doc.nodeAt(position)
    if (carousel?.type.name !== PRODUCT_CAROUSEL_NODE) {
        return
    }
    editor
        .chain()
        .focus()
        .command(({ tr }) => {
            tr.setNodeMarkup(position, undefined, { ...carousel.attrs, ...attributes })
            return true
        })
        .setNodeSelection(position)
        .run()
}

const isProductCarouselSelected = computed(() => !!editorInstance.value?.isActive(PRODUCT_CAROUSEL_NODE))

const ctaButtonAlignmentOptions: Array<{ value: CtaButtonAlignment, label: string, icon: any }> = [
    { value: 'left', label: 'Align left', icon: faAlignLeft },
    { value: 'center', label: 'Align center', icon: faAlignCenter },
    { value: 'right', label: 'Align right', icon: faAlignRight },
]

function openReplaceImageDialog() {
    const image = selectedImage()
    if (!image) {
        return
    }

    positionOfImageToReplace.value = image.position
    showAddImageDialog.value = true
    showDialog.value = true
}

function closeImageDialog() {
    showAddImageDialog.value = false
    showDialog.value = false
    positionOfImageToReplace.value = null
}

const selectedImageAttributes = computed(() =>
    editorInstance.value?.isActive('image') ? editorInstance.value.getAttributes('image') : null
)

const selectedImageWidthPercent = computed(() => imageWidthPercent(selectedImageAttributes.value?.width))

const imageAlignmentOptions: Array<{ value: ImageAlignment, label: string, icon: any }> = [
    { value: 'left', label: 'Align left', icon: faAlignLeft },
    { value: 'none', label: 'Align center', icon: faAlignCenter },
    { value: 'right', label: 'Align right', icon: faAlignRight },
]

function insertYoutubeVideo(url: string) {
    editorInstance.value?.commands.setYoutubeVideo({
        src: url,
        width: 400,
        height: 300,
    })
}

function insertTable(table: DataTable) {
    editorInstance.value
        ?.chain()
        .focus()
        .insertTable({
            rows: table.rows,
            cols: table.columns,
            withHeaderRow: table.withHeader,
        })
        .run()
}


onBeforeUnmount(() => {
    clearTimeout(initialContentTimer)
    editorInstance.value?.destroy()
})

const onEditorClick = () => {
    emits('onEditClick', editorInstance.value)
}

const setVariabel = (value) => {
    const content = `<span class="mention" data-type="mention" data-id="${value}" contenteditable="false">${value}</span>`;
    editorInstance.value?.chain().focus().insertContent(content).run();
};

const mergeTagOptions = computed(() => (props.mergeTags ?? []).map((tag) => ({ label: tag.name, value: tag.value })))

const insertMergeTag = (value: string) => {
    editorInstance.value?.chain().focus().insertContent({ type: 'text', text: value }).run()
}

defineExpose({
    editor: editorInstance
})

const tableBorderWidthOptions = [
    {
        label: ctrans('No border'),
        value: '0px'
    },
    {
        label: '1px',
        value: '1px'
    },
    {
        label: '2px',
        value: '2px'
    },
    {
        label: '4px',
        value: '4px'
    },
    {
        label: '6px',
        value: '6px'
    },
    {
        label: '8px',
        value: '8px'
    }
]

const fontSizeOptions = ['8', '9', '12', '14', '16', '18', '20', '24', '28', '36', '44', '52', '64']

const toRemFontSize = (fontSize: string) => (parseInt(fontSize) / 16).toFixed(4) + 'rem'

const alignOptions = [
    { value: 'left', label: 'Align left', icon: faAlignLeft, toggleKey: 'alignLeft' },
    { value: 'center', label: 'Align center', icon: faAlignCenter, toggleKey: 'alignCenter' },
    { value: 'right', label: 'Align right', icon: faAlignRight, toggleKey: 'alignRight' },
]

const availableAlignOptions = computed(() =>
    alignOptions.filter(option => props.toggle.includes(option.toggleKey))
)

const activeAlignOption = computed(() =>
    availableAlignOptions.value.find(option =>
        editorInstance.value?.isActive({ textAlign: option.value })
    ) ?? null
)

const headingOptions = [
    { level: 1, label: 'Heading 1', icon: faH1, toggleKey: 'heading1' },
    { level: 2, label: 'Heading 2', icon: faH2, toggleKey: 'heading2' },
    { level: 3, label: 'Heading 3', icon: faH3, toggleKey: 'heading3' },
]

const availableHeadingOptions = computed(() =>
    headingOptions.filter(option => props.toggle.includes(option.toggleKey))
)

const activeHeadingOption = computed(() =>
    availableHeadingOptions.value.find(option =>
        editorInstance.value?.isActive('heading', { level: option.level })
    ) ?? null
)

const listOptions = [
    { value: 'bulletList', label: 'Bullet list', icon: faList, toggleKey: 'bulletList' },
    { value: 'orderedList', label: 'Numbered list', icon: faListOl, toggleKey: 'orderedList' },
]

const availableListOptions = computed(() =>
    listOptions.filter(option => props.toggle.includes(option.toggleKey))
)

const activeListOption = computed(() =>
    availableListOptions.value.find(option => editorInstance.value?.isActive(option.value)) ?? null
)

const toggleList = (value: string) => {
    const chain = editorInstance.value?.chain().focus()
    if (!chain) return

    if (value === 'bulletList') {
        chain.toggleBulletList().run()
        return
    }

    chain.toggleOrderedList().run()
}

const hasMoreMenuItems = computed(() =>
    ['blockquote', 'divider', 'image', 'video', 'table', 'query', 'ctaButton', 'scriptBlock', 'productCarousel']
        .some(key => props.toggle.includes(key))
)

const showBubble = ref(true)
const userCloseBubble = ref(false)
const lastSelection = ref<{ from: number; to: number } | null>(null)

const shouldShowBubble = ({ editor }: any) => {
  if (!editor) return false
  if (isPickingColor.value) return true
  if (!showBubble.value) return false
  return editor.isFocused && !showDialog.value
}

const startPickingColor = () => {
  if (isPickingColor.value) return

  const selection = editorInstance.value?.state.selection
  colorSelection.value = selection ? { from: selection.from, to: selection.to } : null
  isPickingColor.value = true
}

const chainOnPickedSelection = () => {
  const chain = editorInstance.value?.chain()
  if (!chain) return null

  if (colorSelection.value) {
    chain.setTextSelection(colorSelection.value)
  }

  return chain
}

const applyTextColor = (color: string) => {
  pickedTextColor.value = color
  chainOnPickedSelection()?.setColor(color).run()
}

const applyHighlightColor = (color: string) => {
  pickedHighlightColor.value = color
  chainOnPickedSelection()?.setHighlight({ color }).run()
}

const textColorValue = computed(
  () => pickedTextColor.value || editorInstance.value?.getAttributes('textStyle').color || '#000000'
)

const highlightColorValue = computed(
  () => pickedHighlightColor.value || editorInstance.value?.getAttributes('highlight').color || '#000000'
)

const onColorPickerOpen = () => {
  openColorPickers.value += 1
  startPickingColor()
}

const onColorPickerClose = () => {
  openColorPickers.value = Math.max(0, openColorPickers.value - 1)

  if (openColorPickers.value > 0) return

  finishPickingColor()
}

const finishPickingColor = () => {
  if (!isPickingColor.value) return

  isPickingColor.value = false
  colorSelection.value = null
  pickedTextColor.value = null
  pickedHighlightColor.value = null

  if (editorInstance.value?.isFocused) return

  showBubble.value = false
  lastSelection.value = null
  key.value = ulid()
  emits('blur')
}


const closeBubble = () => {
  showBubble.value = false
  userCloseBubble.value = true
  key.value = ulid()
}

watch(editorInstance, (editor) => {
  if (!editor) return

  // BLUR: always hide, except while the color picker holds the focus
  editor.on('blur', () => {
    if (isPickingColor.value) return

    showBubble.value = false
    lastSelection.value = null
  })

  // FOCUS: auto mode shows bubble immediately
  editor.on('focus', () => {
    if (!userCloseBubble.value) {
      showBubble.value = true
    }
  })

  // SELECTION HANDLING
  editor.on('selectionUpdate', ({ editor }) => {
    const { from, to } = editor.state.selection
    const hasSelection = from !== to

    // MANUAL MODE
    if (userCloseBubble.value) {
      showBubble.value = hasSelection
      lastSelection.value = hasSelection ? { from, to } : null
      return
    }

    // AUTO MODE
    showBubble.value = true
    lastSelection.value = hasSelection ? { from, to } : null
  })
})


let initialContentTimer: ReturnType<typeof setTimeout> | undefined

onMounted(async () => {
  await nextTick()

  initialContentTimer = setTimeout(() => {
    if (editorInstance.value && !editorInstance.value.isDestroyed) {
      contentResult.value = editorInstance.value.getHTML()
    }
  }, 250)
})

</script>

<template>
    <div id="tiptap" class="divide-y divide-gray-400">
        <Teleport to="body" v-if="editorInstance && !showDialog">
            <BubbleMenu
                :key="key"
                :shouldShow="shouldShowBubble"
                :options="bubbleMenuOptions"
                :append-to="appendBubbleMenuToBody"
                :editor="editorInstance"
                data-bubble-menu
                class="z-[9999] w-max max-w-[92vw]"
            >

                <div class="rounded-lg border border-gray-200 bg-white p-1 shadow-lg isolate">

                    <!-- Primary row: everyday formatting, always one line -->
                    <section
                        class="flex flex-nowrap items-center overflow-visible divide-x divide-gray-200">

                        <!-- History -->
                        <TiptapToolbarGroup v-if="toggle.includes('undo') || toggle.includes('redo')"
                            class="px-1 first:pl-0">
                            <TiptapToolbarButton v-if="toggle.includes('undo')" :label="ctrans('Undo')"
                                @click="editorInstance?.chain().focus().undo().run()"
                                :disabled="!editorInstance?.can().chain().focus().undo().run()">
                                <FontAwesomeIcon :icon="faUndo" class="h-4 w-4" fixed-width />
                            </TiptapToolbarButton>
                            <TiptapToolbarButton v-if="toggle.includes('redo')" :label="ctrans('Redo')"
                                @click="editorInstance?.chain().focus().redo().run()"
                                :disabled="!editorInstance?.can().chain().focus().redo().run()">
                                <FontAwesomeIcon :icon="faRedo" class="h-4 w-4" fixed-width />
                            </TiptapToolbarButton>
                        </TiptapToolbarGroup>

                        <!-- Typeface -->
                        <TiptapToolbarGroup v-if="toggle.includes('fontFamily') || toggle.includes('fontSize')"
                            class="px-1 first:pl-0">
                            <TiptapToolbarDropdown v-if="toggle.includes('fontFamily')" :label="ctrans('Font family')"
                                :menu-height="240"
                                :is-active="!!editorInstance?.getAttributes('textStyle').fontFamily">
                                <template #trigger>
                                    <FontAwesomeIcon :icon="faFont" class="h-4 w-4" fixed-width />
                                    <span class="max-w-[5.5rem] truncate text-xs">
                                        {{ editorInstance?.getAttributes('textStyle').fontFamily || ctrans('Font') }}
                                    </span>
                                    <FontAwesomeIcon :icon="faChevronDown" class="h-2.5 w-2.5 opacity-60" fixed-width />
                                </template>
                                <template #menu="{ close }">
                                    <div class="max-h-56 w-48 overflow-y-auto">
                                        <button type="button"
                                            class="flex w-full items-center px-3 py-1.5 text-left text-sm text-red-600 hover:bg-gray-100"
                                            @click="editorInstance?.chain().focus().unsetFontFamily().run(); close()">
                                            {{ ctrans('Clear font') }}
                                        </button>
                                        <button v-for="font in fontFamilies" :key="font.value" type="button"
                                            class="flex w-full items-center px-3 py-1.5 text-left text-sm transition-colors"
                                            :class="editorInstance?.getAttributes('textStyle').fontFamily === font.value
                                                ? 'bg-[var(--app-accent-soft)] text-[var(--app-accent-deep)]'
                                                : 'text-gray-700 hover:bg-gray-100'"
                                            :style="{ fontFamily: font.value }"
                                            @click="editorInstance?.chain().focus().setFontFamily(font.value).run(); close()">
                                            <span>
                                                {{ font.label }}
                                                <FontNotFor :languages="font.notFor" />
                                            </span>
                                        </button>
                                    </div>
                                </template>
                            </TiptapToolbarDropdown>

                            <TiptapToolbarDropdown v-if="toggle.includes('fontSize')" :label="ctrans('Font size')"
                                :menu-height="240"
                                :is-active="!!editorInstance?.getAttributes('textStyle').fontSize">
                                <template #trigger>
                                    <FontAwesomeIcon :icon="faTextSize" class="h-4 w-4" fixed-width />
                                    <span v-if="editorInstance?.getAttributes('textStyle').fontSize"
                                        class="text-xs font-semibold">
                                        {{ fontSizeInPixels(editorInstance?.getAttributes('textStyle').fontSize) }}
                                    </span>
                                    <FontAwesomeIcon :icon="faChevronDown" class="h-2.5 w-2.5 opacity-60" fixed-width />
                                </template>
                                <template #menu="{ close }">
                                    <div class="max-h-56 w-28 overflow-y-auto">
                                        <button type="button"
                                            class="flex w-full items-center px-3 py-1.5 text-left text-sm text-red-600 hover:bg-gray-100"
                                            @click="editorInstance?.chain().focus().unsetFontSize().run(); close()">
                                            {{ ctrans('Clear') }}
                                        </button>
                                        <button v-for="fontsize in fontSizeOptions" :key="fontsize" type="button"
                                            class="flex w-full items-center justify-between px-3 py-1.5 text-left text-sm transition-colors"
                                            :class="editorInstance?.getAttributes('textStyle').fontSize === toRemFontSize(fontsize)
                                                ? 'bg-[var(--app-accent-soft)] text-[var(--app-accent-deep)]'
                                                : 'text-gray-700 hover:bg-gray-100'"
                                            @click="editorInstance?.chain().focus().setFontSize(toRemFontSize(fontsize)).run(); close()">
                                            <span>{{ fontsize }}px</span>
                                        </button>
                                    </div>
                                </template>
                            </TiptapToolbarDropdown>
                        </TiptapToolbarGroup>

                        <!-- Heading: one button, full choice on open -->
                        <TiptapToolbarGroup v-if="availableHeadingOptions.length" class="px-1 first:pl-0">
                            <TiptapToolbarDropdown :label="ctrans('Heading')" :menu-height="60"
                                :is-active="!!activeHeadingOption">
                                <template #trigger>
                                    <FontAwesomeIcon :icon="activeHeadingOption?.icon ?? faHeading"
                                        class="h-4 w-4" fixed-width />
                                    <FontAwesomeIcon :icon="faChevronDown" class="h-2.5 w-2.5 opacity-60" fixed-width />
                                </template>
                                <template #menu="{ close }">
                                    <div class="flex items-center gap-0.5 px-1">
                                        <button v-for="option in availableHeadingOptions" :key="option.level"
                                            type="button" v-tooltip="ctrans(option.label)"
                                            :aria-label="ctrans(option.label)"
                                            class="inline-flex h-7 w-7 items-center justify-center rounded transition-colors"
                                            :class="activeHeadingOption?.level === option.level
                                                ? 'bg-[var(--app-accent-soft)] text-[var(--app-accent-deep)]'
                                                : 'text-gray-600 hover:bg-[var(--app-accent-soft)]'"
                                            @click="editorInstance?.chain().focus().toggleHeading({ level: option.level }).run(); close()">
                                            <FontAwesomeIcon :icon="option.icon" class="h-4 w-4" fixed-width />
                                        </button>
                                    </div>
                                </template>
                            </TiptapToolbarDropdown>
                        </TiptapToolbarGroup>

                        <!-- Lists: one button, full choice on open -->
                        <TiptapToolbarGroup v-if="availableListOptions.length" class="px-1 first:pl-0">
                            <TiptapToolbarDropdown :label="ctrans('Lists')" :menu-height="60"
                                :is-active="!!activeListOption">
                                <template #trigger>
                                    <FontAwesomeIcon :icon="activeListOption?.icon ?? faList" class="h-4 w-4" fixed-width />
                                    <FontAwesomeIcon :icon="faChevronDown" class="h-2.5 w-2.5 opacity-60" fixed-width />
                                </template>
                                <template #menu="{ close }">
                                    <div class="flex items-center gap-0.5 px-1">
                                        <button v-for="option in availableListOptions" :key="option.value"
                                            type="button" v-tooltip="ctrans(option.label)"
                                            :aria-label="ctrans(option.label)"
                                            class="inline-flex h-7 w-7 items-center justify-center rounded transition-colors"
                                            :class="activeListOption?.value === option.value
                                                ? 'bg-[var(--app-accent-soft)] text-[var(--app-accent-deep)]'
                                                : 'text-gray-600 hover:bg-[var(--app-accent-soft)]'"
                                            @click="toggleList(option.value); close()">
                                            <FontAwesomeIcon :icon="option.icon" class="h-4 w-4" fixed-width />
                                        </button>
                                    </div>
                                </template>
                            </TiptapToolbarDropdown>
                        </TiptapToolbarGroup>

                        <!-- Character formatting -->
                        <TiptapToolbarGroup
                            v-if="toggle.includes('bold') || toggle.includes('italic') || toggle.includes('underline') || toggle.includes('strikethrough') || toggle.includes('color') || toggle.includes('highlight')"
                            class="px-1 first:pl-0">
                            <TiptapToolbarButton v-if="toggle.includes('bold')" :label="ctrans('Bold')"
                                :is-active="editorInstance?.isActive('bold')"
                                @click="editorInstance?.chain().focus().toggleBold().run()">
                                <FontAwesomeIcon :icon="faBold" class="h-4 w-4" fixed-width />
                            </TiptapToolbarButton>

                            <TiptapToolbarButton v-if="toggle.includes('italic')" :label="ctrans('Italic')"
                                :is-active="editorInstance?.isActive('italic')"
                                @click="editorInstance?.chain().focus().toggleItalic().run()">
                                <FontAwesomeIcon :icon="faItalic" class="h-4 w-4" fixed-width />
                            </TiptapToolbarButton>

                            <TiptapToolbarButton v-if="toggle.includes('underline')" :label="ctrans('Underline')"
                                :is-active="editorInstance?.isActive('underline')"
                                @click="editorInstance?.chain().focus().toggleUnderline().run()">
                                <FontAwesomeIcon :icon="faUnderline" class="h-4 w-4" fixed-width />
                            </TiptapToolbarButton>

                            <TiptapToolbarButton v-if="toggle.includes('strikethrough')" :label="ctrans('Strikethrough')"
                                :is-active="editorInstance?.isActive('strike')"
                                @click="editorInstance?.chain().focus().toggleStrike().run()">
                                <FontAwesomeIcon :icon="faStrikethrough" class="h-4 w-4" fixed-width />
                            </TiptapToolbarButton>

                            <TiptapToolbarButton v-if="toggle.includes('color')" :label="ctrans('Text Color')" :preserve-selection="false">
                                <EditorColorPicker :color="textColorValue" :label="ctrans('Text Color')" @open="onColorPickerOpen"
                                    @close="onColorPickerClose" @changeColor="applyTextColor">
                                    <template #button>
                                        <div class="flex h-5 w-5 cursor-pointer items-center justify-center rounded"
                                            :aria-label="ctrans('Text Color')"
                                            :style="{ color: editorInstance.getAttributes('textStyle').color || 'gray' }">
                                            <FontAwesomeIcon :icon="faTint" class="text-sm" fixed-width />
                                        </div>
                                    </template>
                                </EditorColorPicker>
                            </TiptapToolbarButton>

                            <TiptapToolbarButton v-if="toggle.includes('highlight')" :label="ctrans('Text highlight')" :preserve-selection="false">
                                <EditorColorPicker :color="highlightColorValue" :label="ctrans('Text highlight')" @open="onColorPickerOpen"
                                    @close="onColorPickerClose" @changeColor="applyHighlightColor">
                                    <template #button>
                                        <div class="flex h-5 w-5 cursor-pointer items-center justify-center rounded"
                                            :aria-label="ctrans('Text highlight')"
                                            :style="{ backgroundColor: editorInstance?.getAttributes('highlight').color }">
                                            <FontAwesomeIcon :icon="faPaintBrushAlt" class="text-sm" fixed-width />
                                        </div>
                                    </template>
                                </EditorColorPicker>
                            </TiptapToolbarButton>
                        </TiptapToolbarGroup>

                        <!-- Alignment: one button, full choice on open -->
                        <TiptapToolbarGroup v-if="availableAlignOptions.length" class="px-1 first:pl-0">
                            <TiptapToolbarDropdown :label="ctrans('Text alignment')" :menu-height="60"
                                :is-active="!!activeAlignOption">
                                <template #trigger>
                                    <FontAwesomeIcon :icon="activeAlignOption?.icon ?? faAlignLeft" class="h-4 w-4" fixed-width />
                                    <FontAwesomeIcon :icon="faChevronDown" class="h-2.5 w-2.5 opacity-60" fixed-width />
                                </template>
                                <template #menu="{ close }">
                                    <div class="flex items-center gap-0.5 px-1">
                                        <button v-for="option in availableAlignOptions" :key="option.value"
                                            type="button" v-tooltip="ctrans(option.label)"
                                            :aria-label="ctrans(option.label)"
                                            class="inline-flex h-7 w-7 items-center justify-center rounded transition-colors"
                                            :class="activeAlignOption?.value === option.value
                                                ? 'bg-[var(--app-accent-soft)] text-[var(--app-accent-deep)]'
                                                : 'text-gray-600 hover:bg-[var(--app-accent-soft)]'"
                                            @click="editorInstance?.chain().focus().setTextAlign(option.value).run(); close()">
                                            <FontAwesomeIcon :icon="option.icon" class="h-4 w-4" fixed-width />
                                        </button>
                                    </div>
                                </template>
                            </TiptapToolbarDropdown>
                        </TiptapToolbarGroup>

                        <TiptapToolbarGroup v-if="mergeTags?.length" class="px-1 first:pl-0">
                            <TiptapToolbarButton :label="ctrans('Merge tags')"
                                @click="showMergeTagDialog = true; showDialog = true">
                                <FontAwesomeIcon :icon="faBracketsCurly" class="h-4 w-4" fixed-width />
                            </TiptapToolbarButton>
                        </TiptapToolbarGroup>

                        <!-- Links -->
                        <TiptapToolbarGroup v-if="toggle.includes('link') || toggle.includes('customLink')"
                            class="px-1 first:pl-0">
                            <TiptapToolbarButton v-if="toggle.includes('link')" :label="ctrans('Link')" @click="openLinkDialog"
                                :is-active="editorInstance?.isActive('link')">
                                <FontAwesomeIcon :icon="faLink" class="h-4 w-4" fixed-width />
                            </TiptapToolbarButton>

                            <TiptapToolbarButton v-if="toggle.includes('customLink')"
                                :label="ctrans('Link Internal & External')" @click="openLinkDialogCustom"
                                :is-active="editorInstance?.isActive('link')">
                                <FontAwesomeIcon :icon="faLink" class="h-4 w-4" fixed-width />
                            </TiptapToolbarButton>

                            <TiptapToolbarButton :label="ctrans('Unlink')"
                                @click="editorInstance.chain().focus().unsetLink().run()"
                                :disabled="!editorInstance?.isActive('link')">
                                <FontAwesomeIcon :icon="faUnlink" class="h-4 w-4" fixed-width />
                            </TiptapToolbarButton>
                        </TiptapToolbarGroup>

                        <!-- Clear formatting -->
                        <TiptapToolbarGroup v-if="toggle.includes('clear')" class="px-1 first:pl-0">
                            <TiptapToolbarButton :label="ctrans('Clear formatting')"
                                @click="editorInstance?.chain().focus().unsetAllMarks().run()">
                                <FontAwesomeIcon :icon="faEraser" class="h-4 w-4" fixed-width />
                            </TiptapToolbarButton>
                            <TiptapToolbarButton v-if="stripPastedStyles" :label="ctrans('Paste with formatting')"
                                @click="pasteWithFormatting">
                                <FontAwesomeIcon :icon="faPaste" class="h-4 w-4" fixed-width />
                            </TiptapToolbarButton>
                        </TiptapToolbarGroup>

                        <!-- Everything else, one click away -->
                        <TiptapToolbarGroup v-if="hasMoreMenuItems" class="px-1 first:pl-0">
                            <TiptapToolbarDropdown :label="ctrans('More options')" align-menu="right"
                                :menu-height="320">
                                <template #trigger>
                                    <FontAwesomeIcon :icon="faEllipsisH" class="h-4 w-4" fixed-width />
                                </template>
                                <template #menu="{ close }">
                                    <div class="max-h-80 w-52 overflow-y-auto">
                                        <template
                                            v-if="toggle.includes('image') || toggle.includes('video') || toggle.includes('table') || toggle.includes('blockquote') || toggle.includes('divider') || toggle.includes('ctaButton') || toggle.includes('scriptBlock') || toggle.includes('productCarousel')">
                                            <div class="my-1 h-px bg-gray-200" aria-hidden="true" />
                                            <div class="px-3 py-1 text-[10px] font-semibold uppercase tracking-wide text-gray-400">
                                                {{ ctrans('Insert') }}
                                            </div>
                                            <button v-if="toggle.includes('image')" type="button"
                                                class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm text-gray-700 transition-colors hover:bg-gray-100"
                                                @click="showAddImageDialog = true; showDialog = true; close()">
                                                <FontAwesomeIcon :icon="faImage" class="h-4 w-4" fixed-width />
                                                {{ ctrans('Image') }}
                                            </button>
                                            <button v-if="toggle.includes('ctaButton')" type="button"
                                                class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm text-gray-700 transition-colors hover:bg-gray-100"
                                                @click="openCtaButtonDialog(); close()">
                                                <FontAwesomeIcon :icon="faHandPointer" class="h-4 w-4" fixed-width />
                                                {{ ctrans('Button') }}
                                            </button>
                                            <button v-if="toggle.includes('scriptBlock')" type="button"
                                                class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm text-gray-700 transition-colors hover:bg-gray-100"
                                                @click="openScriptBlockDialog(); close()">
                                                <FontAwesomeIcon :icon="faCode" class="h-4 w-4" fixed-width />
                                                {{ ctrans('Script') }}
                                            </button>
                                            <button v-if="toggle.includes('productCarousel')" type="button"
                                                class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm text-gray-700 transition-colors hover:bg-gray-100"
                                                @click="openProductCarouselDialog(); close()">
                                                <FontAwesomeIcon :icon="faBoxes" class="h-4 w-4" fixed-width />
                                                {{ ctrans('Product carousel') }}
                                            </button>
                                            <button v-if="toggle.includes('video')" type="button"
                                                class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm text-gray-700 transition-colors hover:bg-gray-100"
                                                @click="showAddYoutubeDialog = true; showDialog = true; close()">
                                                <FontAwesomeIcon :icon="faFileVideo" class="h-4 w-4" fixed-width />
                                                {{ ctrans('YouTube video') }}
                                            </button>
                                            <button v-if="toggle.includes('table')" type="button"
                                                class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm text-gray-700 transition-colors hover:bg-gray-100"
                                                @click="showAddTableDialog = true; showDialog = true; close()">
                                                <FontAwesomeIcon :icon="faTable" class="h-4 w-4" fixed-width />
                                                {{ ctrans('Table') }}
                                            </button>
                                            <button v-if="toggle.includes('blockquote')" type="button"
                                                class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm transition-colors"
                                                :class="editorInstance?.isActive('blockquote')
                                                    ? 'bg-[var(--app-accent-soft)] text-[var(--app-accent-deep)]'
                                                    : 'text-gray-700 hover:bg-gray-100'"
                                                @click="editorInstance?.chain().focus().toggleBlockquote().run(); close()">
                                                <FontAwesomeIcon :icon="faQuoteLeft" class="h-4 w-4" fixed-width />
                                                {{ ctrans('Blockquote') }}
                                            </button>
                                            <button v-if="toggle.includes('divider')" type="button"
                                                class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm text-gray-700 transition-colors hover:bg-gray-100"
                                                @click="editorInstance?.chain().focus().setHorizontalRule().run(); close()">
                                                <FontAwesomeIcon :icon="faMinus" class="h-4 w-4" fixed-width />
                                                {{ ctrans('Horizontal line') }}
                                            </button>
                                        </template>

                                        <template v-if="toggle.includes('query')">
                                            <div class="my-1 h-px bg-gray-200" aria-hidden="true" />
                                            <button type="button"
                                                class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm text-gray-700 transition-colors hover:bg-gray-100"
                                                @click="showAddVariableDialog = true; showDialog = true; close()">
                                                <FontAwesomeIcon :icon="faBracketsCurly" class="h-4 w-4"
                                                    fixed-width />
                                                {{ ctrans('Insert variable') }}…
                                            </button>
                                        </template>
                                    </div>
                                </template>
                            </TiptapToolbarDropdown>
                        </TiptapToolbarGroup>

                        <!-- Close -->
                        <div v-if="props.toggle.length" class="px-1 first:pl-0">
                            <button type="button" v-tooltip="ctrans('Close toolbar')"
                                :aria-label="ctrans('Close toolbar')" @mousedown.prevent @click="closeBubble"
                                class="inline-flex h-7 w-7 items-center justify-center rounded text-gray-400 transition-colors hover:bg-red-50 hover:text-red-600">
                                <FontAwesomeIcon :icon="faTimes" class="h-4 w-4" fixed-width />
                            </button>
                        </div>
                    </section>

                    <section v-if="selectedImageAttributes"
                        class="mt-1 flex flex-nowrap items-center gap-0.5 overflow-x-auto border-t border-gray-200 pt-1">
                        <span class="shrink-0 pr-1 text-[10px] font-semibold uppercase tracking-wide text-gray-400">
                            {{ ctrans('Image') }}
                        </span>

                        <TiptapToolbarButton v-for="option in imageAlignmentOptions" :key="option.value"
                            :label="ctrans(option.label)"
                            :is-active="(selectedImageAttributes.float || 'none') === option.value"
                            @click="updateSelectedImage({ float: option.value })">
                            <FontAwesomeIcon :icon="option.icon" class="h-4 w-4" fixed-width />
                        </TiptapToolbarButton>

                        <span class="mx-0.5 h-5 w-px shrink-0 bg-gray-200" aria-hidden="true" />

                        <button v-for="percent in IMAGE_WIDTH_PRESETS" :key="percent" type="button"
                            v-tooltip="ctrans('Width :percent%', { percent })"
                            :aria-label="ctrans('Width :percent%', { percent })"
                            :aria-pressed="selectedImageWidthPercent === percent"
                            class="inline-flex h-7 shrink-0 items-center justify-center rounded px-1.5 text-xs font-medium tabular-nums transition-colors"
                            :class="selectedImageWidthPercent === percent
                                ? 'bg-[var(--app-accent-soft)] text-[var(--app-accent-deep)] hover:bg-[var(--app-accent-muted)]'
                                : 'text-gray-600 hover:bg-[var(--app-accent-soft)]'"
                            @mousedown.prevent
                            @click="updateSelectedImage({ width: toImageWidth(percent) })">
                            {{ percent }}%
                        </button>

                        <span class="mx-0.5 h-5 w-px shrink-0 bg-gray-200" aria-hidden="true" />

                        <TiptapToolbarButton :label="ctrans('Alternative text and exact size')"
                            @click="openImageSettingsDialog">
                            <FontAwesomeIcon :icon="faSlidersH" class="h-4 w-4" fixed-width />
                        </TiptapToolbarButton>
                        <TiptapToolbarButton :label="ctrans('Replace image')" @click="openReplaceImageDialog">
                            <FontAwesomeIcon :icon="faExchange" class="h-4 w-4" fixed-width />
                        </TiptapToolbarButton>
                        <TiptapToolbarButton :label="ctrans('Remove image')"
                            @click="editorInstance?.chain().focus().deleteSelection().run()">
                            <FontAwesomeIcon :icon="faTrashAlt" class="h-4 w-4 text-red-500" fixed-width />
                        </TiptapToolbarButton>
                    </section>

                    <section v-if="selectedCtaButtonAttributes"
                        class="mt-1 flex flex-nowrap items-center gap-0.5 overflow-x-auto border-t border-gray-200 pt-1">
                        <span class="shrink-0 pr-1 text-[10px] font-semibold uppercase tracking-wide text-gray-400">
                            {{ ctrans('Button') }}
                        </span>

                        <TiptapToolbarButton v-for="option in ctaButtonAlignmentOptions" :key="option.value"
                            :label="ctrans(option.label)"
                            :is-active="selectedCtaButtonAttributes.alignment === option.value"
                            @click="alignSelectedCtaButton(option.value)">
                            <FontAwesomeIcon :icon="option.icon" class="h-4 w-4" fixed-width />
                        </TiptapToolbarButton>

                        <span class="mx-0.5 h-5 w-px shrink-0 bg-gray-200" aria-hidden="true" />

                        <TiptapToolbarButton :label="ctrans('Edit button')"
                            @click="openCtaButtonDialog(selectedCtaButton()?.position ?? null)">
                            <FontAwesomeIcon :icon="faSlidersH" class="h-4 w-4" fixed-width />
                        </TiptapToolbarButton>
                        <TiptapToolbarButton :label="ctrans('Remove button')"
                            @click="editorInstance?.chain().focus().deleteSelection().run()">
                            <FontAwesomeIcon :icon="faTrashAlt" class="h-4 w-4 text-red-500" fixed-width />
                        </TiptapToolbarButton>
                    </section>

                    <section v-if="isScriptBlockSelected"
                        class="mt-1 flex flex-nowrap items-center gap-0.5 overflow-x-auto border-t border-gray-200 pt-1">
                        <span class="shrink-0 pr-1 text-[10px] font-semibold uppercase tracking-wide text-gray-400">
                            {{ ctrans('Script') }}
                        </span>
                        <TiptapToolbarButton :label="ctrans('Edit script')"
                            @click="openScriptBlockDialog(editorInstance?.state.selection.from ?? null)">
                            <FontAwesomeIcon :icon="faSlidersH" class="h-4 w-4" fixed-width />
                        </TiptapToolbarButton>
                        <TiptapToolbarButton :label="ctrans('Remove script')"
                            @click="editorInstance?.chain().focus().deleteSelection().run()">
                            <FontAwesomeIcon :icon="faTrashAlt" class="h-4 w-4 text-red-500" fixed-width />
                        </TiptapToolbarButton>
                    </section>

                    <section v-if="isProductCarouselSelected"
                        class="mt-1 flex flex-nowrap items-center gap-0.5 overflow-x-auto border-t border-gray-200 pt-1">
                        <span class="shrink-0 pr-1 text-[10px] font-semibold uppercase tracking-wide text-gray-400">
                            {{ ctrans('Product carousel') }}
                        </span>
                        <TiptapToolbarButton :label="ctrans('Edit products')"
                            @click="openProductCarouselDialog(editorInstance?.state.selection.from ?? null)">
                            <FontAwesomeIcon :icon="faSlidersH" class="h-4 w-4" fixed-width />
                        </TiptapToolbarButton>
                        <TiptapToolbarButton :label="ctrans('Remove product carousel')"
                            @click="editorInstance?.chain().focus().deleteSelection().run()">
                            <FontAwesomeIcon :icon="faTrashAlt" class="h-4 w-4 text-red-500" fixed-width />
                        </TiptapToolbarButton>
                    </section>

                    <!-- Table tools: only while the caret sits inside a table -->
                    <section v-if="editorInstance?.isActive('table')"
                        class="mt-1 flex flex-nowrap items-center gap-0.5 overflow-x-auto border-t border-gray-200 pt-1">
                        <span class="shrink-0 pr-1 text-[10px] font-semibold uppercase tracking-wide text-gray-400">
                            {{ ctrans('Table') }}
                        </span>

                        <TiptapToolbarButton v-if="toggle.includes('color')" :label="ctrans('Color background')" :preserve-selection="false">
                            <div class="relative h-5 w-5">
                                <UtilsColorPicker key="picker_table_background_color"
                                    :color="editorInstance.getAttributes('table')?.backgroundColor || editorInstance.getAttributes('tableCell')?.backgroundColor"
                                    @changeColor="(newColor) => {
                                        editorInstance?.chain().focus().setCellAttribute('backgroundColor', newColor.hex).run()
                                    }" closeButton>
                                    <template #button>
                                        <div class="group relative flex h-5 w-5 items-center justify-center overflow-hidden rounded"
                                            :style="{
                                                backgroundColor: editorInstance.getAttributes('table')?.backgroundColor || editorInstance.getAttributes('tableCell')?.backgroundColor
                                            }">
                                            <FontAwesomeIcon :icon='faPalette' class='text-gray-500' fixed-width
                                                aria-hidden='true' />
                                        </div>
                                    </template>
                                </UtilsColorPicker>
                            </div>
                        </TiptapToolbarButton>

                        <TiptapToolbarButton v-if="toggle.includes('color')" :label="ctrans('Color border')" :preserve-selection="false">
                            <div class="relative h-5 w-5">
                                <UtilsColorPicker key="picker_table_border_color"
                                    :color="editorInstance.getAttributes('tableCell')?.borderColor"
                                    @changeColor="(newColor) => {
                                        editorInstance?.chain().focus().setCellAttribute('borderColor', newColor.hex).run()
                                    }" closeButton
                                    :isEditable="editorInstance.getAttributes('tableCell')?.borderWidth && editorInstance.getAttributes('tableCell')?.borderWidth != '0px'">
                                    <template #before-main-picker>
                                        <div class="mb-2">
                                            <Select size="small"
                                                :modelValue="editorInstance.getAttributes('tableCell')?.borderWidth"
                                                @update:modelValue="(e) => (editorInstance?.chain().focus().setCellAttribute('borderWidth', e).run())"
                                                :options="tableBorderWidthOptions" optionLabel="label"
                                                optionValue="value" :placeholder="ctrans('Select border width')"
                                                fluid />
                                        </div>
                                    </template>

                                    <template #button>
                                        <div class="group relative flex h-5 w-5 items-center justify-center overflow-hidden rounded"
                                            :style="{
                                                color: editorInstance.getAttributes('tableCell')?.borderColor,
                                                background: editorInstance.getAttributes('tableCell')?.borderWidth && editorInstance.getAttributes('tableCell')?.borderWidth != '0px' ? '#d1d5db' : 'none'
                                            }">
                                            <FontAwesomeIcon :icon='fasTable' fixed-width aria-hidden='true' />
                                        </div>
                                    </template>
                                </UtilsColorPicker>
                            </div>
                        </TiptapToolbarButton>

                        <span class="mx-0.5 h-5 w-px shrink-0 bg-gray-200" aria-hidden="true" />

                        <TiptapToolbarButton :label="ctrans('Add column before')"
                            @click="editorInstance?.commands.addColumnBefore()">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" class="h-4 w-4"
                                fill="currentColor">
                                <path
                                    d="M13,2A2,2 0 0,0 11,4V20A2,2 0 0,0 13,22H22V2H13M20,10V14H13V10H20M20,16V20H13V16H20M20,4V8H13V4H20M9,11H6V8H4V11H1V13H4V16H6V13H9V11Z" />
                            </svg>
                        </TiptapToolbarButton>
                        <TiptapToolbarButton :label="ctrans('Add column after')"
                            @click="editorInstance?.commands.addColumnAfter()">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" class="h-4 w-4"
                                fill="currentColor">
                                <path
                                    d="M11,2A2,2 0 0,1 13,4V20A2,2 0 0,1 11,22H2V2H11M4,10V14H11V10H4M4,16V20H11V16H4M4,4V8H11V4H4M15,11H18V8H20V11H23V13H20V16H18V13H15V11Z" />
                            </svg>
                        </TiptapToolbarButton>
                        <TiptapToolbarButton :label="ctrans('Remove column')" @click="editorInstance?.commands.deleteColumn()">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" class="h-4 w-4"
                                fill="currentColor">
                                <path
                                    d="M4,2H11A2,2 0 0,1 13,4V20A2,2 0 0,1 11,22H4A2,2 0 0,1 2,20V4A2,2 0 0,1 4,2M4,10V14H11V10H4M4,16V20H11V16H4M4,4V8H11V4H4M17.59,12L15,9.41L16.41,8L19,10.59L21.59,8L23,9.41L20.41,12L23,14.59L21.59,16L19,13.41L16.41,16L15,14.59L17.59,12Z" />
                            </svg>
                        </TiptapToolbarButton>

                        <span class="mx-0.5 h-5 w-px shrink-0 bg-gray-200" aria-hidden="true" />

                        <TiptapToolbarButton :label="ctrans('Add row before')" @click="editorInstance?.commands.addRowBefore()">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" class="h-4 w-4"
                                fill="currentColor">
                                <path
                                    d="M22,14A2,2 0 0,0 20,12H4A2,2 0 0,0 2,14V21H4V19H8V21H10V19H14V21H16V19H20V21H22V14M4,14H8V17H4V14M10,14H14V17H10V14M20,14V17H16V14H20M11,10H13V7H16V5H13V2H11V5H8V7H11V10Z" />
                            </svg>
                        </TiptapToolbarButton>
                        <TiptapToolbarButton @click="editorInstance?.commands.addRowAfter()" :label="ctrans('Add row after')">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" class="h-4 w-4"
                                fill="currentColor">
                                <path
                                    d="M22,10A2,2 0 0,1 20,12H4A2,2 0 0,1 2,10V3H4V5H8V3H10V5H14V3H16V5H20V3H22V10M4,10H8V7H4V10M10,10H14V7H10V10M20,10V7H16V10H20M11,14H13V17H16V19H13V22H11V19H8V17H11V14Z" />
                            </svg>
                        </TiptapToolbarButton>
                        <TiptapToolbarButton :label="ctrans('Remove row')" @click="editorInstance?.commands.deleteRow()">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" class="h-4 w-4"
                                fill="currentColor">
                                <path
                                    d="M9.41,13L12,15.59L14.59,13L16,14.41L13.41,17L16,19.59L14.59,21L12,18.41L9.41,21L8,19.59L10.59,17L8,14.41L9.41,13M22,9A2,2 0 0,1 20,11H4A2,2 0 0,1 2,9V6A2,2 0 0,1 4,4H20A2,2 0 0,1 22,6V9M4,9H8V6H4V9M10,9H14V6H10V9M16,9H20V6H16V9Z" />
                            </svg>
                        </TiptapToolbarButton>

                        <span class="mx-0.5 h-5 w-px shrink-0 bg-gray-200" aria-hidden="true" />

                        <TiptapToolbarButton :label="ctrans('Merge or split cell')"
                            @click="editorInstance?.commands.mergeOrSplit()">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" class="h-4 w-4"
                                fill="currentColor">
                                <path
                                    d="M5,10H3V4H11V6H5V10M19,18H13V20H21V14H19V18M5,18V14H3V20H11V18H5M21,4H13V6H19V10H21V4M8,13V15L11,12L8,9V11H3V13H8M16,11V9L13,12L16,15V13H21V11H16Z" />
                            </svg>
                        </TiptapToolbarButton>
                        <TiptapToolbarButton @click="editorInstance?.commands.deleteTable()" :label="ctrans('Remove table')">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" class="h-4 w-4"
                                fill="currentColor">
                                <path
                                    d="M15.46,15.88L16.88,14.46L19,16.59L21.12,14.46L22.54,15.88L20.41,18L22.54,20.12L21.12,21.54L19,19.41L16.88,21.54L15.46,20.12L17.59,18L15.46,15.88M4,3H18A2,2 0 0,1 20,5V12.08C18.45,11.82 16.92,12.18 15.68,13H12V17H13.08C12.97,17.68 12.97,18.35 13.08,19H4A2,2 0 0,1 2,17V5A2,2 0 0,1 4,3M4,7V11H10V7H4M12,7V11H18V7H12M4,13V17H10V13H4Z" />
                            </svg>
                        </TiptapToolbarButton>
                    </section>
                </div>
            </BubbleMenu>
        </Teleport>

        <div class="flex flex-col" id="content-editor-container">
            <slot name="editor-content" :editor="editorInstance" :onEditorClick="onEditorClick">
                <EditorContent class="tone-light night:bg-white night:text-gray-900" @click.stop="onEditorClick" :editor="editorInstance" />
            </slot>
            <p v-if="pasteWithFormattingError" class="mt-1 text-xs text-red-500" role="alert">{{ pasteWithFormattingError }}</p>
        </div>

        <TiptapTableDialog
            v-if="showAddTableDialog"
            :show="showAddTableDialog"
            @close="() => { showAddTableDialog = false, showDialog = false; }"
            @insert="insertTable"
        />

        <TiptapLinkCustomDialog
            v-if="showLinkDialogCustom"
            :show="showLinkDialogCustom"
            :attribut="currentLinkInDialog"
            :route-get-internal-link="routeGetInternalLink"
            :key="keyLinkCustomDialog"
            @close="() => { showLinkDialogCustom = false; showDialog = false; }"
            @update="updateLinkCustom"
        />
        <TiptapImageDialog
            v-if="showAddImageDialog"
            :show="showAddImageDialog"
            @close="closeImageDialog"
            @insert="insertImage"
            :uploadImageRoute="uploadImageRoute"
        />
        <TiptapImageSettingsDialog
            v-if="showImageSettingsDialog && imageInSettingsDialog"
            :show="showImageSettingsDialog"
            :image="imageInSettingsDialog.attributes"
            @close="closeImageSettingsDialog"
            @update="saveImageSettings"
        />
        <TiptapScriptBlockDialog
            v-if="showScriptBlockDialog && scriptBlockInDialog"
            :show="showScriptBlockDialog"
            :html="scriptBlockInDialog.html"
            :isNew="scriptBlockInDialog.position === null"
            @close="closeScriptBlockDialog"
            @update="saveScriptBlock"
        />
        <TiptapProductCarouselDialog
            v-if="showProductCarouselDialog && productCarouselInDialog"
            :show="showProductCarouselDialog"
            :attributes="productCarouselInDialog.attributes"
            :isNew="productCarouselInDialog.position === null"
            :routes="productCarouselRoutes"
            @close="closeProductCarouselDialog"
            @update="saveProductCarousel"
        />
        <TiptapCtaButtonDialog
            v-if="showCtaButtonDialog && ctaButtonInDialog"
            :show="showCtaButtonDialog"
            :button="ctaButtonInDialog.attributes"
            :isNew="ctaButtonInDialog.position === null"
            :routeGetInternalLink="routeGetInternalLink"
            @close="closeCtaButtonDialog"
            @update="saveCtaButton"
        />
        <TiptapLinkDialog
            v-if="showLinkDialog"
            :show="showLinkDialog"
            :current-url="currentLinkInDialog"
            :current-text="currentLinkTextInDialog"
            :current-title="currentLinkTitleInDialog"
            :current-target="currentLinkTargetInDialog"
            :underline="currentLinkUnderlineInDialog"
            :showUnderlineOption="typeof linkUnderline === 'boolean'"
            :readyMadeLinks="readyMadeLinks"
            @close="() => { showLinkDialog = false; showDialog = false; }"
            @update="updateLink"
        />

        <TiptapVariableDialog
            v-if="showAddVariableDialog"
            :show="showAddVariableDialog"
            :variables="irisVariable"
            @insert="setVariabel"
            @close="() => { showAddVariableDialog = false; showDialog = false; }"
        />

        <TiptapVariableDialog
            v-if="showMergeTagDialog"
            :show="showMergeTagDialog"
            :variables="mergeTagOptions"
            :header="ctrans('Insert merge tag')"
            :description="ctrans('Pick a merge tag to place at the cursor. It is replaced with the recipient\'s details when the email is sent.')"
            @insert="insertMergeTag"
            @close="() => { showMergeTagDialog = false; showDialog = false; }"
        />

        <TiptapVideoDialog
            v-if="showAddYoutubeDialog"
            :show="showAddYoutubeDialog"
            @insert="insertYoutubeVideo"
            @close="() => { showAddYoutubeDialog = false; showDialog = false; }"
        />


    </div>
</template>


<style scoped>

/* .BubbleMenu {
  position: fixed !important;
  top: 10px;
  left: 50%;
  transform: translateX(-50%);
  z-index: 50;
} */

:deep(.font-inter) {
    font-family: "Inter", sans-serif;
}

.editor-class p {
    display: block;
    margin-block-start: 0em;
    margin-block-end: 0em;
    margin-inline-start: 0px;
    margin-inline-end: 0px;
    unicode-bidi: isolate;
}

:deep([data-cta-button].ProseMirror-selectednode a) {
    outline: 2px solid #3b82f6;
    outline-offset: 2px;
}

:deep(.ProseMirror) {
    @apply focus:outline-none px-0 py-0 min-h-[10px] relative;
}

:deep(.editor-class) {
    @apply flex flex-col;
}

/* :deep(.editor-class p) {
    @apply leading-4 mb-0 mt-0 mr-0 ml-0
} */

:deep(.editor-class p) {
    display: block;
    margin-block-start: 0em;
    margin-block-end: 0em;
    margin-inline-start: 0px;
    margin-inline-end: 0px;
    unicode-bidi: isolate;
    text-shadow: 1px 1px 1px rgba(0, 0, 0, 0.1);
}

:deep(.editor-class h1) {
    @apply text-4xl font-semibold;
}

:deep(.editor-class h2) {
    @apply text-3xl font-semibold mt-0 mb-0 mr-0 ml-0;
}

:deep(.editor-class h3) {
    @apply text-2xl font-semibold !important;
}

:deep(.editor-class ol),
:deep(.editor-class ul) {
    @apply ml-8 list-outside mt-2;
}

:deep(.editor-class ol) {
    @apply list-decimal;
}

:deep(.editor-class ul) {
    @apply list-disc;
}

:deep(.editor-class ol li),
:deep(.editor-class ul li) {
    @apply mt-[0.3rem] first:mt-0;
}

:deep(.editor-class blockquote) {
    @apply italic border-l-4 border-gray-300 p-4 py-2 ml-6 mt-6 mb-2 bg-gray-50;
}

:deep(.editor-class a) {
    @apply hover:cursor-pointer;
}

:deep(.editor-class hr) {
    @apply border-gray-400 my-4;
}

:deep(.editor-class table) {
    @apply border-none table-fixed border-collapse w-full my-4;
}

:deep(.editor-class table th),
:deep(.editor-class table td) {
    @apply border border-gray-400 py-2 px-4 text-left relative;
}

:deep(.editor-class table th) {
    @apply bg-blue-100 font-semibold;
}

:deep(.editor-class .tableWrapper) {
    @apply overflow-auto;
}

:deep(.ProseMirror iframe) {
    @apply w-full h-auto max-w-[480px] min-h-[320px] aspect-video mr-6;
}

:deep(.ProseMirror h3) {
    margin-block-end: 0em;
    @apply m-0;
}

/* :deep(.ProseMirror img) {
    @apply mr-6 w-full max-w-[480px] max-h-[320px] object-contain object-center;
} */

:deep(.ProseMirror img.ProseMirror-selectednode),
:deep(.ProseMirror div[data-youtube-video]) {
    @apply cursor-move;
}

:deep(.ProseMirror .selectedCell:after) {
    @apply z-[2] absolute inset-0 bg-gray-400/30 pointer-events-none content-[''];
}

:deep(.ProseMirror-gapcursor) {
    @apply hidden pointer-events-none relative;
    @apply after:content-[''] after:block after:relative after:h-5 after:border-l after:border-t-0 after:border-black after:mt-1;
}

:deep(.ProseMirror-gapcursor:after) {
    animation: ProseMirror-cursor-blink 1.1s steps(2, start) infinite;
}

:deep(.mention) {
    background-color: #F6F2FF;
    border-radius: 0.4rem;
    box-decoration-break: clone;
    color: #6A00F5;
    padding: 0.1rem 0.3rem;
}

/*
:deep(.ProseMirror > p > br:first-child:last-child) {
  display: none;
} */


@keyframes ProseMirror-cursor-blink {
    to {
        visibility: hidden;
    }
}

:deep(.ProseMirror-focused .ProseMirror-gapcursor) {
    @apply block;
}

:deep(p.is-editor-empty:first-child::before){
    color: gray;
    content: attr(data-placeholder);
    float: left;
    height: 0;
    pointer-events: none;
}
</style>
