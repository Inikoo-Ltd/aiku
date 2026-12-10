export type TaxNumberStatus = "empty" | "country_missing" | "valid" | "invalid"

export const taxNumberStatus = (
	number: string | null | undefined,
	countryCode: string | null | undefined,
	isValidVatNumber: (prefixedNumber: string) => boolean,
): TaxNumberStatus => {
	if (!number) {
		return "empty"
	}

	if (!countryCode) {
		return "country_missing"
	}

	const vatPrefix = /^gr$/i.test(countryCode) ? "EL" : countryCode
	const typedNumber = String(number).trim()
	const numberWithoutPrefix = typedNumber.replace(new RegExp(`^(${countryCode}|${vatPrefix})`, "i"), "")

	return [typedNumber, numberWithoutPrefix].some((candidate) => isValidVatNumber(vatPrefix + candidate)) ? "valid" : "invalid"
}

export type TaxNumberCheckResult = "valid" | "invalid" | "pending" | "not_checked"

export const taxNumberCheckResult = (
	status: string | null | undefined,
	valid: boolean | null | undefined,
	type?: string | null,
): TaxNumberCheckResult => {
	if (status === "invalid") {
		return "invalid"
	}

	if (status === "valid" || valid) {
		return "valid"
	}

	if (status !== "unknown") {
		return "invalid"
	}

	return type && type !== "eu-vat" ? "not_checked" : "pending"
}

export const taxNumberCheckDisplay: Record<TaxNumberCheckResult, { icon: string; colorClass: string; label: string }> = {
	valid: { icon: "fas fa-check-circle", colorClass: "text-green-600", label: "Valid" },
	invalid: { icon: "fas fa-exclamation-circle", colorClass: "text-red-600", label: "Invalid" },
	pending: { icon: "fad fa-spinner-third", colorClass: "text-yellow-600", label: "Pending" },
	not_checked: { icon: "fas fa-exclamation-circle", colorClass: "text-gray-500", label: "Not checked" },
}
