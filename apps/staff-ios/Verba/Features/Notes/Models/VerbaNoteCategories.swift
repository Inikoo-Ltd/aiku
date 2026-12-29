//
//  Author Louis Perez
//  Created on 29-12-2026-15h-30m
//  Github: https://github.com/louis-perez
//  Copyright: 2026
//

import Foundation
import Observation

struct VerbaNoteCategory: Codable, Hashable, Identifiable, Sendable {
    let id: String
    var name: String
    var items: [String]
}

struct VerbaNoteGroup: Identifiable {
    let category: VerbaNoteCategory?
    let notes: [VerbaNoteItem]

    var id: String { category?.id ?? "other" }
}

/// The categories of a person's normal notes. The Hidden folder has none: aiku can read the names.
@MainActor
@Observable
final class VerbaNoteCategories {
    private static let most = 30
    private static let foldedKey = "verba.notes.foldedCategories"

    private(set) var list: [VerbaNoteCategory] = []
    private(set) var isLoaded = false
    private(set) var problem: VerbaWriteProblem?
    private(set) var folded = Set(UserDefaults.standard.stringArray(forKey: VerbaNoteCategories.foldedKey) ?? [])

    @ObservationIgnored private var saved: [VerbaNoteCategory] = []
    @ObservationIgnored private var waitingSaves = 0
    @ObservationIgnored private var asks = 0
    @ObservationIgnored private var hasNewer = false
    @ObservationIgnored private var isForgotten = false
    @ObservationIgnored private var saving: Task<Void, Never>?
    private let api: VerbaNotesAPI

    init(api: VerbaNotesAPI) {
        self.api = api
    }

    func forget() {
        isForgotten = true
        folded = []
        UserDefaults.standard.removeObject(forKey: Self.foldedKey)
    }

    func toggleFolded(_ id: String) {
        folded.formSymmetricDifference([id])
        UserDefaults.standard.set(folded.sorted(), forKey: Self.foldedKey)
    }

    var canAdd: Bool { isLoaded && list.count < Self.most }

    func category(of noteID: String) -> VerbaNoteCategory? {
        list.first { $0.items.contains(noteID) }
    }

    func groups(_ notes: [VerbaNoteItem], isSearching: Bool) -> [VerbaNoteGroup] {
        let places = Dictionary(list.flatMap { category in category.items.map { ($0, category.id) } }, uniquingKeysWith: { first, _ in first })
        let categorised = list.map { category in VerbaNoteGroup(category: category, notes: notes.filter { places[$0.id] == category.id }) }
        let rest = VerbaNoteGroup(category: nil, notes: notes.filter { places[$0.id] == nil })
        return categorised.filter { !isSearching || !$0.notes.isEmpty } + (isSearching && rest.notes.isEmpty ? [] : [rest])
    }

    func refresh() async {
        guard waitingSaves == 0 else {
            hasNewer = true
            return
        }
        asks += 1
        let ask = asks
        guard let categories = try? await api.categories(), ask == asks else { return }
        saved = categories
        list = categories
        isLoaded = true
    }

    @discardableResult
    func create(name: String, noteID: String?) -> Bool {
        let name = VerbaChatCategory.cleanName(name)
        guard !name.isEmpty, canAdd else { return false }
        let id = "c" + String(Int(Date.now.timeIntervalSince1970 * 1000), radix: 36) + String(Int.random(in: 0..<1_679_616), radix: 36)
        save(without(noteID) + [VerbaNoteCategory(id: id, name: name, items: noteID.map { [$0] } ?? [])])
        return true
    }

    func rename(_ id: String, to name: String) {
        let name = VerbaChatCategory.cleanName(name)
        guard !name.isEmpty, let index = list.firstIndex(where: { $0.id == id }), list[index].name != name else { return }
        var next = list
        next[index].name = name
        save(next)
    }

    func canMove(_ id: String, by step: Int) -> Bool {
        list.firstIndex { $0.id == id }.map { list.indices.contains($0 + step) } ?? false
    }

    func move(_ id: String, by step: Int) {
        guard canMove(id, by: step), let index = list.firstIndex(where: { $0.id == id }) else { return }
        var next = list
        next.swapAt(index, index + step)
        save(next)
    }

    func delete(_ id: String) {
        guard list.contains(where: { $0.id == id }) else { return }
        save(list.filter { $0.id != id })
    }

    func move(noteID: String, to id: String?) {
        guard category(of: noteID)?.id != id, id == nil || list.contains(where: { $0.id == id }) else { return }
        var next = without(noteID)
        if let index = next.firstIndex(where: { $0.id == id }) {
            next[index].items.append(noteID)
        }
        save(next)
    }

    private func without(_ noteID: String?) -> [VerbaNoteCategory] {
        list.map { category in
            var kept = category
            kept.items.removeAll { $0 == noteID }
            return kept
        }
    }

    private func save(_ next: [VerbaNoteCategory]) {
        guard isLoaded else { return }
        asks += 1
        waitingSaves += 1
        list = next
        let previous = saving
        saving = Task {
            await previous?.value
            guard !isForgotten else { return }
            do {
                saved = try await api.save(categories: next)
            } catch {
                hasNewer = true
                problem = VerbaWriteProblem(text: L10n.text("Your categories could not be saved. Try again."))
            }
            waitingSaves -= 1
            guard waitingSaves == 0 else { return }
            list = saved
            if hasNewer {
                hasNewer = false
                await refresh()
            }
        }
    }
}
