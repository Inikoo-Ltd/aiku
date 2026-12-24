import words from "./words.json"

const WORDS_IN_PASSPHRASE = 7

function randomBelow(limit: number) {
    const fair = Math.floor(0x1_0000_0000 / limit) * limit
    const value = new Uint32Array(1)
    do {
        crypto.getRandomValues(value)
    } while (value[0] >= fair)
    return value[0] % limit
}

export const sevenWords = () => Array.from({ length: WORDS_IN_PASSPHRASE }, () => words[randomBelow(words.length)]).join(" ")
