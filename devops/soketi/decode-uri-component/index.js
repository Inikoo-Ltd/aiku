module.exports = (encoded) => {
    try {
        return decodeURIComponent(encoded)
    } catch {
        return encoded
    }
}
