/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-40m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

export interface TintaDownload {
	platform: "windows" | "macos-arm" | "macos-intel" | "linux"
	label: string
	size: number
	url: string
}

export type PrintStationTone = "none" | "ok" | "warn" | "off"

export interface PrintStationPrinter {
	id: number
	name: string
	station_name: string
	through: "station" | "printnode"
	is_set_up: boolean
	tone: PrintStationTone
	state_text: string
	advice: string
	last_print: string
	printnode_printer_id: number | null
	used_by: string
	papers: string[]
	paper: string | null
	shrink_to_fit: boolean
	counts: { sent: number; printnode: number; no_answer: number }
}

export interface PrintStationComputer {
	id: number
	name: string
	computer: string
	computer_name: string
	state: "online" | "offline" | "waiting"
	state_text: string
	is_shared: boolean
	can_be_shared: boolean
	printers: PrintStationPrinter[]
}

export interface PrintStationsOverview {
	stations: PrintStationComputer[]
	attention: { printer_id: number; text: string }[]
	switched: number
	total: number
}

export interface PrintStationPrints {
	rows: {
		id: number
		time: string
		printer: string
		computer: string
		what: string
		outcome: { tone: PrintStationTone; text: string }
		asked_by: string
	}[]
	previous: string | null
	next: string | null
	filters: { station: number | null; printer: number | null; period: "today" | "yesterday" | "week"; problems: boolean }
	stations: { id: number; name: string }[]
	printers: { id: number; station_id: number; name: string }[]
}

export interface PrinterOption {
	value: number
	label: string
	name: string
	computer: string
	group: string
	through: "station" | "printnode"
	is_online: boolean
	is_virtual: boolean
}
