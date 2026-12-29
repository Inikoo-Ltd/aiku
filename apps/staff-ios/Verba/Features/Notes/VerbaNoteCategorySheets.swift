//
//  Author Louis Perez
//  Created on 29-12-2026-15h-30m
//  Github: https://github.com/louis-perez
//  Copyright: 2026
//

import SwiftUI

struct VerbaMoveNoteToCategorySheet: View {
    let noteID: String
    let onDone: () -> Void
    @State private var isNaming = false
    @State private var name = ""
    private var categories: VerbaNoteCategories { VerbaNotesStore.shared.categories }

    var body: some View {
        let current = categories.category(of: noteID)
        VerbaSheet(title: "Move to category") {
            ForEach(categories.list) { category in
                Button {
                    categories.move(noteID: noteID, to: category.id)
                    onDone()
                } label: {
                    HStack(spacing: 14) {
                        Image(systemName: "folder")
                            .font(.system(size: 17))
                            .foregroundStyle(VerbaColor.muted)
                            .frame(width: 24)
                        Text(verbatim: category.name)
                            .font(.system(size: 16))
                            .foregroundStyle(VerbaColor.text)
                            .lineLimit(1)
                        Spacer()
                        if category.id == current?.id {
                            Image(systemName: "checkmark")
                                .font(.system(size: 14, weight: .semibold))
                                .foregroundStyle(VerbaColor.text)
                        }
                    }
                    .frame(minHeight: 46)
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
            }
            if !categories.list.isEmpty {
                VerbaSheetDivider()
            }
            if isNaming {
                VerbaCategoryNameField(name: $name, buttonTitle: "Create", focusesOnAppear: true) {
                    if categories.create(name: name, noteID: noteID) {
                        onDone()
                    }
                }
                .padding(.vertical, 4)
            } else if categories.canAdd {
                VerbaSheetRow(systemImage: "folder.badge.plus", title: "New category…") {
                    isNaming = true
                }
            }
            if current != nil {
                VerbaSheetRow(systemImage: "folder.badge.minus", title: "Remove from category") {
                    categories.move(noteID: noteID, to: nil)
                    onDone()
                }
            }
        }
    }
}

struct VerbaManageNoteCategorySheet: View {
    let categoryID: String
    let onDone: () -> Void
    @State private var name = ""
    @State private var isDeleting = false
    private var categories: VerbaNoteCategories { VerbaNotesStore.shared.categories }
    private var categoryName: String { categories.list.first { $0.id == categoryID }?.name ?? "" }

    var body: some View {
        VerbaSheet(title: "Category") {
            VerbaCategoryNameField(name: $name, buttonTitle: "Rename") {
                categories.rename(categoryID, to: name)
                onDone()
            }
            .padding(.bottom, 4)
            if categories.canMove(categoryID, by: -1) {
                VerbaSheetRow(systemImage: "arrow.up", title: "Move up") {
                    categories.move(categoryID, by: -1)
                }
            }
            if categories.canMove(categoryID, by: 1) {
                VerbaSheetRow(systemImage: "arrow.down", title: "Move down") {
                    categories.move(categoryID, by: 1)
                }
            }
            VerbaSheetDivider()
            VerbaSheetRow(systemImage: "trash", title: "Delete category", tint: VerbaColor.badge) {
                isDeleting = true
            }
            Text(L10n.text("Its notes go back to the list. They are not deleted."))
                .font(.system(size: 12))
                .foregroundStyle(VerbaColor.muted)
        }
        .onAppear {
            name = categoryName
        }
        .alert(L10n.format("Delete %@?", categoryName), isPresented: $isDeleting) {
            Button(L10n.text("Delete category"), role: .destructive) {
                categories.delete(categoryID)
                onDone()
            }
            Button(L10n.text("Cancel"), role: .cancel) {}
        } message: {
            Text(L10n.text("Its notes go back to the list. They are not deleted."))
        }
    }
}

struct VerbaNoteCategoryHeader: View {
    let category: VerbaNoteCategory?
    let isCollapsed: Bool
    let onToggle: () -> Void
    let onManage: () -> Void

    var body: some View {
        HStack(spacing: 0) {
            Button(action: onToggle) {
                HStack(spacing: 6) {
                    Image(systemName: isCollapsed ? "chevron.right" : "chevron.down")
                        .font(.system(size: 9, weight: .bold))
                    Text(verbatim: category?.name ?? L10n.text("Other notes"))
                        .font(.system(size: 13, weight: .semibold))
                        .lineLimit(1)
                    Spacer()
                }
                .foregroundStyle(VerbaColor.textSoft)
                .frame(minHeight: 34)
                .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            if let category {
                Button(action: onManage) {
                    Image(systemName: "ellipsis")
                        .font(.system(size: 14, weight: .semibold))
                        .foregroundStyle(VerbaColor.muted)
                        .frame(width: 44, height: 34)
                        .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityLabel(Text(L10n.format("Category %@", category.name)))
            }
        }
    }
}
