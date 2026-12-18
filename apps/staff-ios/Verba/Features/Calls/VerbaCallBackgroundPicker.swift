import PhotosUI
import SwiftUI

struct VerbaCallBackgroundPicker: View {
    @State private var photo: PhotosPickerItem?
    @State private var isPicking = false
    @State private var isUploading = false
    @State private var problem: String?
    private let calls = VerbaCallCenter.shared

    private let columns = Array(repeating: GridItem(.flexible(), spacing: 8), count: 4)

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            LazyVGrid(columns: columns, spacing: 8) {
                choiceTile(.none, title: "No background effect") { symbol("nosign") }
                choiceTile(.blur, title: "Blur background") { symbol("drop") }
                ForEach(VerbaCallBackgroundPreset.allCases, id: \.self) { preset in
                    choiceTile(.preset(preset), title: preset.title) {
                        LinearGradient(colors: preset.stops.map { Color(hex: $0) }, startPoint: .topLeading, endPoint: .bottomTrailing)
                    }
                }
                if let uploaded = calls.background.uploaded {
                    choiceTile(.upload, title: "Your picture") {
                        Image(decorative: uploaded, scale: 1).resizable().scaledToFill()
                    }
                    .overlay(alignment: .topTrailing) { removeButton }
                }
                uploadTile
            }
            if let problem {
                hint(problem, colour: VerbaColor.callRecording)
            } else if calls.background.uploaded != nil {
                hint("Your picture stays on this device.", colour: VerbaColor.muted)
            }
        }
        .onAppear { calls.background.loadUploaded() }
        .onChange(of: photo) { _, item in
            guard let item else { return }
            take(item)
        }
    }

    private func choiceTile<Content: View>(_ choice: VerbaCallBackgroundChoice, title: String, @ViewBuilder content: @escaping () -> Content) -> some View {
        let isChosen = calls.background.choice == choice
        return Button {
            problem = nil
            calls.chooseBackground(choice)
        } label: {
            tile(isChosen: isChosen, content: content)
        }
        .buttonStyle(.plain)
        .accessibilityLabel(Text(L10n.text(title)))
        .accessibilityAddTraits(isChosen ? .isSelected : [])
    }

    private var uploadTile: some View {
        Button {
            problem = nil
            isPicking = true
        } label: {
            tile(isChosen: false) {
                if isUploading {
                    ProgressView()
                } else {
                    symbol("square.and.arrow.up")
                }
            }
        }
        .buttonStyle(.plain)
        .disabled(isUploading)
        .photosPicker(isPresented: $isPicking, selection: $photo, matching: .images)
        .accessibilityLabel(Text(L10n.text(calls.background.uploaded == nil ? "Upload a picture" : "Replace your picture")))
    }

    private var removeButton: some View {
        Button {
            calls.removeBackgroundPicture()
        } label: {
            Image(systemName: "xmark")
                .font(.system(size: 10, weight: .bold))
                .foregroundStyle(.white)
                .frame(width: 22, height: 22)
                .background(Color.black.opacity(0.8), in: Circle())
                .padding(3)
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(Text(L10n.text("Remove your picture")))
    }

    private func tile<Content: View>(isChosen: Bool, @ViewBuilder content: () -> Content) -> some View {
        Color.clear
            .frame(height: 48)
            .overlay { content() }
            .clipShape(RoundedRectangle(cornerRadius: 8))
            .overlay {
                RoundedRectangle(cornerRadius: 8)
                    .strokeBorder(isChosen ? VerbaColor.accent : VerbaColor.line, lineWidth: isChosen ? 3 : 1)
            }
            .contentShape(Rectangle())
    }

    private func symbol(_ name: String) -> some View {
        Image(systemName: name)
            .font(.system(size: 16))
            .foregroundStyle(VerbaColor.text)
    }

    private func hint(_ text: String, colour: Color) -> some View {
        Text(L10n.text(text))
            .font(.system(size: 12))
            .foregroundStyle(colour)
            .fixedSize(horizontal: false, vertical: true)
    }

    private func take(_ item: PhotosPickerItem) {
        problem = nil
        isUploading = true
        Task {
            do {
                guard let data = try await item.loadTransferable(type: Data.self) else { throw VerbaCallBackgroundError() }
                try await calls.background.keepUploaded(data)
                calls.chooseBackground(.upload)
            } catch {
                problem = "Could not read that picture."
            }
            isUploading = false
            photo = nil
        }
    }
}
