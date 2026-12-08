import PhotosUI
import SwiftUI
import UIKit
import UniformTypeIdentifiers

enum VerbaMention {
    static let maxSuggestions = 6

    static func query(in draft: String) -> String? {
        guard let last = draft.components(separatedBy: .whitespacesAndNewlines).last, last.hasPrefix("@") else { return nil }
        return String(last.dropFirst())
    }

    static func suggestions(for query: String, in participants: [VerbaParticipant]) -> [VerbaParticipant] {
        let matching = participants.filter { person in
            query.isEmpty || person.name.localizedCaseInsensitiveContains(query) || (person.handle ?? "").localizedCaseInsensitiveContains(query)
        }
        return Array(matching.prefix(maxSuggestions))
    }

    static func inserting(_ handle: String, into draft: String) -> String {
        guard let last = draft.components(separatedBy: .whitespacesAndNewlines).last, last.hasPrefix("@") else {
            return draft + "@\(handle) "
        }
        return String(draft.dropLast(last.count)) + "@\(handle) "
    }
}

struct VerbaComposer: View {
    @Bindable var store: VerbaChatStore
    let participants: [VerbaParticipant]
    let placeholder: String
    @State private var isPickingPhotos = false
    @State private var isTakingPhoto = false
    @State private var isImporting = false
    @State private var photoItems: [PhotosPickerItem] = []
    @FocusState private var isFocused: Bool
    private let hub = VerbaHubStore.shared

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            if let reply = store.replyTo {
                replyPreview(reply)
            }
            if !store.attachments.isEmpty {
                attachmentChips
            }
            if let problem = store.sendError {
                FieldError(problem)
            }
            if let upload = store.tooBig {
                FieldError(L10n.format("%@ is too big to send. The limit is %lld MB.", upload.name, upload.maxBytes / 1024 / 1024))
            }
            if store.isSending, !store.attachments.isEmpty {
                HelperText("Sending… big files can take a minute")
            }
            if let query = VerbaMention.query(in: store.draft) {
                mentionSuggestions(VerbaMention.suggestions(for: query, in: participants))
            }
            HStack(alignment: .bottom, spacing: 6) {
                addMenu
                FieldBox(isFocused: isFocused, height: 44, growsVertically: true) {
                    TextField(placeholder, text: $store.draft, axis: .vertical)
                        .font(.aiku(15))
                        .foregroundStyle(AikuColor.text)
                        .lineLimit(1...6)
                        .focused($isFocused)
                        .padding(.horizontal, 14)
                        .padding(.vertical, 10)
                        .accessibilityLabel("Message")
                        .accessibilityIdentifier("verba.message")
                }
                Button {
                    Task { await store.send() }
                } label: {
                    Group {
                        if store.isSending {
                            ProgressView()
                        } else {
                            AppIcon.send.image.font(.system(size: 18, weight: .semibold))
                        }
                    }
                    .foregroundStyle(store.canSend ? AikuColor.link : AikuColor.faint)
                    .frame(width: 44, height: 44)
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .disabled(!store.canSend)
                .accessibilityLabel("Send")
                .accessibilityIdentifier("verba.send")
            }
        }
        .photosPicker(isPresented: $isPickingPhotos, selection: $photoItems, maxSelectionCount: max(VerbaUpload.maxCount - store.attachments.count, 1), matching: .images)
        .onChange(of: photoItems) { _, items in
            guard !items.isEmpty else { return }
            Task {
                var added: [VerbaUpload] = []
                for (offset, item) in items.enumerated() {
                    guard let data = try? await item.loadTransferable(type: Data.self) else { continue }
                    let jpeg = UIImage(data: data)?.jpegData(compressionQuality: 0.8) ?? data
                    added.append(VerbaUpload(name: "photo-\(store.attachments.count + offset + 1).jpg", mimeType: "image/jpeg", data: jpeg))
                }
                photoItems = []
                store.add(added)
            }
        }
        .fullScreenCover(isPresented: $isTakingPhoto) {
            VerbaCameraPicker { image in
                isTakingPhoto = false
                guard let image, let jpeg = image.jpegData(compressionQuality: 0.8) else { return }
                store.add([VerbaUpload(name: "photo-\(store.attachments.count + 1).jpg", mimeType: "image/jpeg", data: jpeg)])
            }
            .ignoresSafeArea()
        }
        .fileImporter(isPresented: $isImporting, allowedContentTypes: [.item], allowsMultipleSelection: true) { result in
            guard case .success(let urls) = result else { return }
            store.add(urls.prefix(VerbaUpload.maxCount).compactMap(Self.upload(from:)))
        }
    }

    private var addMenu: some View {
        Menu {
            Button {
                isPickingPhotos = true
            } label: {
                Label(L10n.text("Photo library"), systemImage: AppIcon.photo.rawValue)
            }
            if UIImagePickerController.isSourceTypeAvailable(.camera) {
                Button {
                    isTakingPhoto = true
                } label: {
                    Label(L10n.text("Take a photo"), systemImage: AppIcon.camera.rawValue)
                }
            }
            Button {
                isImporting = true
            } label: {
                Label(L10n.text("Choose a file"), systemImage: AppIcon.document.rawValue)
            }
        } label: {
            AppIcon.plus.image
                .font(.system(size: 20, weight: .medium))
                .foregroundStyle(store.canAddAttachments ? AikuColor.text2 : AikuColor.faint)
                .frame(width: 44, height: 44)
                .contentShape(Rectangle())
        }
        .disabled(!store.canAddAttachments || store.isSending)
        .accessibilityLabel("Add photos or files")
        .accessibilityIdentifier("verba.add")
    }

    private func replyPreview(_ reply: VerbaMessage) -> some View {
        HStack(spacing: 8) {
            Rectangle().fill(AikuColor.link).frame(width: 3, height: 32)
            VStack(alignment: .leading, spacing: 1) {
                Text(L10n.format("Replying to %@", VerbaFormat.firstName(hub.name(of: reply.userId, fallback: reply.userName))))
                    .font(.aiku(12, .bold))
                    .foregroundStyle(AikuColor.link)
                Text(verbatim: reply.body ?? L10n.text("Attachment"))
                    .font(.aiku(12))
                    .foregroundStyle(AikuColor.text3)
                    .lineLimit(1)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            IconButton(.close, label: "Cancel reply") { store.replyTo = nil }
        }
    }

    private var attachmentChips: some View {
        ScrollView(.horizontal, showsIndicators: false) {
            HStack(spacing: 6) {
                ForEach(store.attachments) { upload in
                    HStack(spacing: 4) {
                        (upload.isImage ? AppIcon.photo : upload.isVideo ? AppIcon.video : AppIcon.document).image
                            .font(.system(size: 13))
                            .foregroundStyle(AikuColor.text3)
                        Text(verbatim: upload.name)
                            .font(.aiku(12))
                            .foregroundStyle(AikuColor.text)
                            .lineLimit(1)
                            .truncationMode(.middle)
                            .frame(maxWidth: 140)
                        IconButton(.close, label: L10n.format("Remove %@", upload.name), size: 36) { store.remove(upload) }
                    }
                    .padding(.leading, 8)
                    .background(AikuColor.surface2, in: RoundedRectangle(cornerRadius: 8))
                }
            }
        }
    }

    @ViewBuilder
    private func mentionSuggestions(_ people: [VerbaParticipant]) -> some View {
        if !people.isEmpty {
            VStack(spacing: 0) {
                ForEach(Array(people.enumerated()), id: \.element.id) { index, person in
                    if index > 0 {
                        RowDivider()
                    }
                    Button {
                        store.draft = VerbaMention.inserting(person.handle ?? "", into: store.draft)
                    } label: {
                        HStack(spacing: 10) {
                            VerbaPersonAvatar(name: person.name, url: hub.avatarURL(of: person.id) ?? person.avatar?.url, size: 28)
                            Text(verbatim: hub.name(of: person.id, fallback: person.name))
                                .font(.aiku(14, .semibold))
                                .foregroundStyle(AikuColor.text)
                            Text(verbatim: "@\(person.handle ?? "")")
                                .font(.aiku(13))
                                .foregroundStyle(AikuColor.text3)
                            Spacer(minLength: 0)
                        }
                        .padding(.horizontal, 10)
                        .frame(minHeight: 44)
                        .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel(L10n.format("Mention %@", person.name))
                }
            }
            .cardSurface(radius: 8)
        }
    }

    private static func upload(from url: URL) -> VerbaUpload? {
        let isScoped = url.startAccessingSecurityScopedResource()
        defer {
            if isScoped {
                url.stopAccessingSecurityScopedResource()
            }
        }
        guard let data = try? Data(contentsOf: url, options: .mappedIfSafe) else { return nil }
        let mime = UTType(filenameExtension: url.pathExtension)?.preferredMIMEType ?? "application/octet-stream"
        return VerbaUpload(name: url.lastPathComponent, mimeType: mime, data: data)
    }
}

struct VerbaCameraPicker: UIViewControllerRepresentable {
    let onDone: (UIImage?) -> Void

    func makeUIViewController(context: Context) -> UIImagePickerController {
        let picker = UIImagePickerController()
        picker.sourceType = .camera
        picker.delegate = context.coordinator
        return picker
    }

    func updateUIViewController(_ controller: UIImagePickerController, context: Context) {}

    func makeCoordinator() -> Coordinator {
        Coordinator(onDone: onDone)
    }

    final class Coordinator: NSObject, UIImagePickerControllerDelegate, UINavigationControllerDelegate {
        let onDone: (UIImage?) -> Void

        init(onDone: @escaping (UIImage?) -> Void) {
            self.onDone = onDone
        }

        func imagePickerController(_ picker: UIImagePickerController, didFinishPickingMediaWithInfo info: [UIImagePickerController.InfoKey: Any]) {
            onDone(info[.originalImage] as? UIImage)
        }

        func imagePickerControllerDidCancel(_ picker: UIImagePickerController) {
            onDone(nil)
        }
    }
}
