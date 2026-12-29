import SwiftUI

struct VerbaCategoryNameField: View {
    @Binding var name: String
    let buttonTitle: String
    var focusesOnAppear = false
    let onSubmit: () -> Void
    @FocusState private var isFocused: Bool

    var body: some View {
        HStack(spacing: 8) {
            TextField(L10n.text("Category name"), text: $name)
                .font(.system(size: 15))
                .autocorrectionDisabled()
                .padding(.horizontal, 12)
                .frame(height: 42)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
                .onChange(of: name) { _, newValue in
                    let short = VerbaChatCategory.shortened(newValue)
                    if short != newValue {
                        name = short
                    }
                }
                .onSubmit(onSubmit)
                .focused($isFocused)
                .onAppear { isFocused = focusesOnAppear }
                .accessibilityIdentifier("verba.category.name")
            VerbaPrimaryButton(title: buttonTitle, isCompact: true, action: onSubmit)
                .disabled(isEmpty)
                .opacity(isEmpty ? 0.5 : 1)
        }
    }

    private var isEmpty: Bool {
        name.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty
    }
}

struct VerbaMoveToCategorySheet: View {
    let chatID: String
    let section: VerbaSection
    let onDone: () -> Void
    @State private var isNaming = false
    @State private var name = ""
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet(title: "Move to category") {
            ForEach(store.categories(in: section)) { category in
                Button {
                    store.moveChat(chatID, toCategory: category.id)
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
            if !store.categories(in: section).isEmpty {
                VerbaSheetDivider()
            }
            if isNaming {
                VerbaCategoryNameField(name: $name, buttonTitle: "Create", focusesOnAppear: true) {
                    if store.createCategory(in: section, name: name, chatID: chatID) {
                        onDone()
                    }
                }
                .padding(.vertical, 4)
            } else if store.canAddCategory(in: section) {
                VerbaSheetRow(systemImage: "folder.badge.plus", title: "New category…") {
                    isNaming = true
                }
            }
            if current != nil {
                VerbaSheetRow(systemImage: "folder.badge.minus", title: "Remove from category") {
                    store.moveChat(chatID, toCategory: nil)
                    onDone()
                }
            }
        }
    }

    private var current: VerbaChatCategory? {
        store.chat(chatID).flatMap { store.category(of: $0, in: section) }
    }
}

struct VerbaManageCategorySheet: View {
    let categoryID: String
    let onDone: () -> Void
    @State private var name = ""
    @State private var isDeleting = false
    private let store = VerbaStore.shared
    private var categoryName: String { store.chatCategories.first { $0.id == categoryID }?.name ?? "" }

    var body: some View {
        VerbaSheet(title: "Category") {
            VerbaCategoryNameField(name: $name, buttonTitle: "Rename") {
                store.renameCategory(categoryID, to: name)
                onDone()
            }
            .padding(.bottom, 4)
            if store.canMoveCategory(categoryID, by: -1) {
                VerbaSheetRow(systemImage: "arrow.up", title: "Move up") {
                    store.moveCategory(categoryID, by: -1)
                }
            }
            if store.canMoveCategory(categoryID, by: 1) {
                VerbaSheetRow(systemImage: "arrow.down", title: "Move down") {
                    store.moveCategory(categoryID, by: 1)
                }
            }
            VerbaSheetDivider()
            VerbaSheetRow(systemImage: "trash", title: "Delete category", tint: VerbaColor.badge) {
                isDeleting = true
            }
            Text("Its chats go back to the list. They are not deleted.")
                .font(.system(size: 12))
                .foregroundStyle(VerbaColor.muted)
        }
        .onAppear {
            name = categoryName
        }
        .alert(L10n.format("Delete %@?", categoryName), isPresented: $isDeleting) {
            Button(L10n.text("Delete category"), role: .destructive) {
                store.deleteCategory(categoryID)
                onDone()
            }
            Button(L10n.text("Cancel"), role: .cancel) {}
        } message: {
            Text(L10n.text("Its chats go back to the list. They are not deleted."))
        }
    }
}
