import { phrase } from "../i18n"
import { faFile, faFileArchive, faFileAudio, faFileExcel, faFileImage, faFilePdf, faFileSlides, faFileVideo, faFileWord, type IconDefinition } from "../icons"
import { extensionOf } from "./preview"

export interface FileType {
    extensions: string[]
    label: string
    colour: string
    icon: IconDefinition
}

export const FILE_TYPES: FileType[] = [
    { extensions: ["pdf"], label: phrase("PDF"), colour: "#d4483b", icon: faFilePdf },
    { extensions: ["doc", "docx", "odt", "rtf"], label: phrase("Word document"), colour: "#2f6fd6", icon: faFileWord },
    { extensions: ["xls", "xlsx", "xlsm", "ods", "csv"], label: phrase("Spreadsheet"), colour: "#1e8a4f", icon: faFileExcel },
    { extensions: ["ppt", "pptx", "odp", "key"], label: phrase("Presentation"), colour: "#d4692b", icon: faFileSlides },
    { extensions: ["zip", "rar", "7z", "tar", "gz"], label: phrase("Archive"), colour: "#b7801f", icon: faFileArchive },
    { extensions: ["png", "jpg", "jpeg", "gif", "webp", "svg", "bmp", "heic"], label: phrase("Image"), colour: "#c83f7a", icon: faFileImage },
    { extensions: ["mp4", "mov", "webm", "mkv", "avi", "m4v"], label: phrase("Video"), colour: "#7c5cff", icon: faFileVideo },
    { extensions: ["mp3", "wav", "ogg", "m4a", "flac"], label: phrase("Audio"), colour: "#0f8f9a", icon: faFileAudio },
]

export const OTHER_FILE: FileType = { extensions: [], label: phrase("File"), colour: "#5b6b84", icon: faFile }

export const fileTypeOf = (name: string): FileType => FILE_TYPES.find((type) => type.extensions.includes(extensionOf(name))) ?? OTHER_FILE
