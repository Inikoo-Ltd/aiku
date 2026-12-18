export const isChristmasSeason = (date: Date = new Date()): boolean => date.getMonth() === 11 || (date.getMonth() === 0 && date.getDate() <= 6)
