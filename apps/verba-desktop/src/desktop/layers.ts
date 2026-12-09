let openLayers = 0

export function claimLayer(): number {
    openLayers += 1
    return 90 + openLayers * 2
}

export function releaseLayer() {
    openLayers = Math.max(0, openLayers - 1)
}
