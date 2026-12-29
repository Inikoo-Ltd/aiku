import Foundation

enum ScanKey: Equatable, Sendable {
    case typed(Character)
    case enter
    case modifier
    case other
}

struct ScanKeyResult: Equatable, Sendable {
    let isConsumed: Bool
    var code: String?
    var isCutShort = false

    static let passed = ScanKeyResult(isConsumed: false)
    static let swallowed = ScanKeyResult(isConsumed: true)
    static let cutShort = ScanKeyResult(isConsumed: true, isCutShort: true)
}

struct HardwareScanDetector: Sendable {
    static let defaultMaxKeyGapMillis = 50
    static let defaultMinCodeLength = 3
    static let defaultMaxPauseMillis = 300
    static let defaultNewStartMillis = 1_000

    private let maxKeyGapMillis: Int
    private let minCodeLength: Int
    private let maxPauseMillis: Int
    private let newStartMillis: Int

    private var burst = ""
    private var keyGaps: [Int] = []
    private var lastKeyAt = 0
    private var hasLostStart = false
    private var hasSeenFastKeys = false

    init(
        maxKeyGapMillis: Int = HardwareScanDetector.defaultMaxKeyGapMillis,
        minCodeLength: Int = HardwareScanDetector.defaultMinCodeLength,
        maxPauseMillis: Int = HardwareScanDetector.defaultMaxPauseMillis,
        newStartMillis: Int = HardwareScanDetector.defaultNewStartMillis
    ) {
        self.maxKeyGapMillis = maxKeyGapMillis
        self.minCodeLength = minCodeLength
        self.maxPauseMillis = maxPauseMillis
        self.newStartMillis = newStartMillis
    }

    mutating func onKey(_ key: ScanKey, atMillis time: Int) -> ScanKeyResult {
        switch key {
        case .typed(let character):
            return onTyped(character, atMillis: time)
        case .enter:
            return onEnter(atMillis: time)
        case .modifier:
            return .passed
        case .other:
            reset()
            return .passed
        }
    }

    mutating func reset() {
        burst = ""
        keyGaps = []
        hasLostStart = false
        hasSeenFastKeys = false
    }

    private var isTypedByMachine: Bool {
        guard !keyGaps.isEmpty else { return false }
        return keyGaps.sorted()[(keyGaps.count - 1) / 2] <= maxKeyGapMillis
    }

    private var isTypedByHand: Bool {
        !keyGaps.isEmpty && !isTypedByMachine
    }

    private mutating func onTyped(_ character: Character, atMillis time: Int) -> ScanKeyResult {
        if !burst.isEmpty {
            let gap = time - lastKeyAt
            if gap <= maxPauseMillis {
                keyGaps.append(gap)
                hasSeenFastKeys = hasSeenFastKeys || gap <= maxKeyGapMillis
            } else if gap <= newStartMillis, !isTypedByHand {
                burst = ""
                keyGaps = []
                hasLostStart = true
            } else {
                reset()
            }
        }
        if burst.isEmpty, !hasLostStart, character.isWhitespace {
            return .passed
        }
        burst.append(character)
        lastKeyAt = time
        return .swallowed
    }

    private mutating func onEnter(atMillis time: Int) -> ScanKeyResult {
        let code = burst.trimmingCharacters(in: .whitespaces)
        let gap = time - lastKeyAt
        let isWholeCode = burst.count >= minCodeLength && !code.isEmpty && isTypedByMachine
        let result: ScanKeyResult
        if burst.isEmpty || gap > newStartMillis {
            result = .passed
        } else if hasLostStart, hasSeenFastKeys {
            result = .cutShort
        } else if !isWholeCode || hasLostStart {
            result = .passed
        } else if gap > maxPauseMillis {
            result = .cutShort
        } else {
            result = ScanKeyResult(isConsumed: true, code: code)
        }
        reset()
        return result
    }
}

struct RepeatedScanFilter: Sendable {
    static let defaultQuietMillis = 2_000

    private let quietMillis: Int
    private var lastCode: String?
    private var lastSeenAt = 0

    init(quietMillis: Int = RepeatedScanFilter.defaultQuietMillis) {
        self.quietMillis = quietMillis
    }

    mutating func accepts(_ code: String, atMillis time: Int) -> Bool {
        let isRepeat = code == lastCode && time - lastSeenAt <= quietMillis
        lastCode = code
        lastSeenAt = time
        return !isRepeat
    }
}
