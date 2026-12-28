export const isChristmasSeason = (date: Date = new Date()): boolean => date.getMonth() === 11 || (date.getMonth() === 0 && date.getDate() <= 6)

const yearlyOccasions: { key: string, from: string, to: string, leadDays?: number }[] = [
    { key: "christmas", from: "12-01", to: "01-06", leadDays: 0 },
    { key: "new-year", from: "01-01", to: "01-01" },
    { key: "three-kings", from: "01-06", to: "01-06" },
    { key: "candlemas", from: "02-02", to: "02-02" },
    { key: "valentines-day", from: "02-14", to: "02-14" },
    { key: "martisor", from: "03-01", to: "03-01" },
    { key: "revolution-day", from: "03-15", to: "03-15" },
    { key: "st-george", from: "04-23", to: "04-23" },
    { key: "freedom-day", from: "04-25", to: "04-25" },
    { key: "witches-night", from: "04-30", to: "04-30" },
    { key: "republic-day", from: "06-02", to: "06-02" },
    { key: "midsummer", from: "06-23", to: "06-24" },
    { key: "yorkshire-day", from: "08-01", to: "08-01" },
    { key: "ferragosto", from: "08-15", to: "08-15" },
    { key: "st-stephen", from: "08-20", to: "08-20" },
    { key: "ukraine-independence", from: "08-24", to: "08-24" },
    { key: "mexico-independence", from: "09-15", to: "09-16" },
    { key: "halloween", from: "10-31", to: "10-31" },
    { key: "day-of-the-dead", from: "11-01", to: "11-02" },
    { key: "bonfire-night", from: "11-05", to: "11-05" },
    { key: "lucia", from: "12-13", to: "12-13" },
]

const datedOccasions: Record<string, [string, string][]> = {
    "fat-thursday": [["2027-02-04", "2027-02-04"], ["2028-02-24", "2028-02-24"], ["2029-02-08", "2029-02-08"]],
    "carnival": [["2027-02-06", "2027-02-09"], ["2028-02-26", "2028-02-29"], ["2029-02-10", "2029-02-13"]],
    "pancake-day": [["2027-02-09", "2027-02-09"], ["2028-02-29", "2028-02-29"], ["2029-02-13", "2029-02-13"]],
    "chinese-new-year": [["2027-02-06", "2027-02-08"], ["2028-01-26", "2028-01-28"], ["2029-02-13", "2029-02-15"]],
    "galungan": [["2027-01-13", "2027-01-14"], ["2027-08-11", "2027-08-12"], ["2028-03-08", "2028-03-09"], ["2028-10-04", "2028-10-05"], ["2029-05-02", "2029-05-03"], ["2029-11-28", "2029-11-29"]],
    "nyepi": [["2027-03-08", "2027-03-09"], ["2028-03-26", "2028-03-27"], ["2029-03-15", "2029-03-15"]],
    "eid-al-fitr": [["2027-03-10", "2027-03-11"], ["2028-02-26", "2028-02-28"], ["2029-02-14", "2029-02-16"]],
    "holi": [["2027-03-21", "2027-03-23"], ["2028-03-10", "2028-03-11"], ["2029-02-27", "2029-03-01"]],
    "easter": [["2027-03-26", "2027-03-29"], ["2028-04-14", "2028-04-17"], ["2029-03-30", "2029-04-02"]],
    "mothers-day": [
        ["2027-03-07", "2027-03-07"], ["2027-05-02", "2027-05-02"], ["2027-05-10", "2027-05-10"],
        ["2028-03-26", "2028-03-26"], ["2028-05-07", "2028-05-07"], ["2028-05-10", "2028-05-10"],
        ["2029-03-11", "2029-03-11"], ["2029-05-06", "2029-05-06"], ["2029-05-10", "2029-05-10"],
    ],
    "dragon-boat": [["2027-06-09", "2027-06-09"], ["2028-05-28", "2028-05-28"], ["2029-06-16", "2029-06-16"]],
    "swedish-midsummer": [["2027-06-25", "2027-06-26"], ["2028-06-23", "2028-06-24"], ["2029-06-22", "2029-06-23"]],
    "mid-autumn": [["2027-09-15", "2027-09-15"], ["2028-10-03", "2028-10-03"], ["2029-09-22", "2029-09-22"]],
    "dashain": [["2027-10-07", "2027-10-10"], ["2028-09-25", "2028-09-28"], ["2029-10-13", "2029-10-16"]],
    "tihar": [["2027-10-27", "2027-10-31"], ["2028-10-15", "2028-10-19"], ["2029-11-04", "2029-11-08"]],
    "diwali": [["2027-10-29", "2027-10-29"], ["2028-10-17", "2028-10-17"], ["2029-11-05", "2029-11-05"]],
    "orthodox-easter": [["2027-04-30", "2027-05-03"], ["2028-04-14", "2028-04-17"], ["2029-04-06", "2029-04-09"]],
}

const dayOf = (date: Date): string => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`

const shiftDay = (day: string, days: number): string => {
    const [year, month, dayOfMonth] = day.split("-").map(Number)

    return dayOf(new Date(year, month - 1, dayOfMonth + days))
}

const daysBackToFriday = (day: string): number => {
    const [year, month, dayOfMonth] = day.split("-").map(Number)
    const weekday = new Date(year, month - 1, dayOfMonth).getDay()

    return weekday === 6 ? 1 : weekday === 0 ? 2 : 0
}

const occasionWindows = (year: number): { key: string, from: string, starts: string, to: string }[] => [
    ...yearlyOccasions.flatMap(({ key, from, to, leadDays }) => [year - 1, year, year + 1].map((startYear) => ({
        key,
        from: shiftDay(`${startYear}-${from}`, -(leadDays ?? daysBackToFriday(`${startYear}-${from}`))),
        starts: `${startYear}-${from}`,
        to: `${from <= to ? startYear : startYear + 1}-${to}`,
    }))),
    ...Object.entries(datedOccasions).flatMap(([key, dates]) => dates.map(([from, to]) => ({ key, from: shiftDay(from, -daysBackToFriday(from)), starts: from, to }))),
]

export const seasonalOccasionsOn = (date: Date = new Date()): string[] => {
    const today = dayOf(date)

    return occasionWindows(date.getFullYear())
        .filter(({ from, to }) => from <= today && today <= to)
        .sort((first, second) => Number(second.starts <= today) - Number(first.starts <= today)
            || (first.starts <= today ? second.starts.localeCompare(first.starts) : first.starts.localeCompare(second.starts)))
        .map(({ key }) => key)
}

export const seasonalOccasionKeys = (): string[] => [...yearlyOccasions.map(({ key }) => key), ...Object.keys(datedOccasions)]

export const seasonalMovingKeys = (): string[] => Object.keys(datedOccasions)

export const seasonalDatesOf = (key: string): [string, string][] => datedOccasions[key] ?? []

export const seasonalCalendarLastYear = (): number => Math.min(...Object.values(datedOccasions).map((dates) => Number(dates[dates.length - 1][0].slice(0, 4))))
