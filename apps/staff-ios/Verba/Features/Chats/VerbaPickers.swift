import PhotosUI
import SwiftUI
import UniformTypeIdentifiers

struct VerbaEmojiPickerSheet: View {
    var offersCustom = false
    let onPick: (String) -> Void
    @State private var filter = ""
    @State private var topLine: String?
    private let settings = VerbaSettings.shared

    private struct Cell: Hashable {
        let glyph: String
        let label: String
        let baseForm: String
    }

    private struct Section {
        let key: String
        let title: String
        let icon: String
        let cells: [Cell]
    }

    private struct Line: Identifiable {
        let id: String
        let sectionKey: String
        let title: String?
        let cells: [Cell]
    }

    private static let columns = 8

    var body: some View {
        VerbaSheet {
            HStack(spacing: 8) {
                TextField("", text: $filter, prompt: Text("Find an emoji").foregroundStyle(VerbaColor.faint))
                    .font(.system(size: 14))
                    .textInputAutocapitalization(.never)
                    .autocorrectionDisabled()
                    .padding(.horizontal, 12)
                    .frame(height: 44)
                    .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 8))
                    .accessibilityLabel(L10n.text("Find an emoji"))
                    .accessibilityIdentifier("verba.emoji.field")
                toneMenu
            }
            if !isSearching {
                categoryBar
            }
            ScrollView {
                LazyVStack(alignment: .leading, spacing: 0) {
                    ForEach(lines) { line in
                        lineView(line)
                    }
                    if isSearching, lines.isEmpty {
                        Text("No emoji found")
                            .font(.system(size: 14))
                            .foregroundStyle(VerbaColor.muted)
                            .padding(.vertical, 16)
                    }
                }
                .scrollTargetLayout()
            }
            .scrollPosition(id: $topLine, anchor: .top)
            .frame(height: 460)
        }
    }

    private var isSearching: Bool { !filter.trimmingCharacters(in: .whitespaces).isEmpty }

    private var tone: Int { settings.emojiTone }

    private var currentTone: VerbaSkinTone {
        VerbaEmojiCatalogue.skinTones.first { $0.tone == tone } ?? VerbaEmojiCatalogue.skinTones[0]
    }

    private var toneMenu: some View {
        Menu {
            ForEach(VerbaEmojiCatalogue.skinTones, id: \.tone) { option in
                Button {
                    settings.emojiTone = option.tone
                } label: {
                    if option.tone == tone {
                        Label("\(option.hand)  \(L10n.text(option.title))", systemImage: "checkmark")
                    } else {
                        Text(verbatim: "\(option.hand)  \(L10n.text(option.title))")
                    }
                }
            }
        } label: {
            Text(verbatim: currentTone.hand)
                .font(.system(size: 22))
                .frame(width: 44, height: 44)
                .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 8))
        }
        .accessibilityLabel(L10n.format("Skin tone: %@", L10n.text(currentTone.title)))
    }

    private var categoryBar: some View {
        ScrollView(.horizontal, showsIndicators: false) {
            HStack(spacing: 2) {
                ForEach(sections, id: \.key) { section in
                    let isCurrent = section.key == currentSectionKey
                    Button {
                        topLine = "\(section.key)-heading"
                    } label: {
                        Text(verbatim: section.icon)
                            .font(.system(size: 20))
                            .grayscale(isCurrent ? 0 : 1)
                            .opacity(isCurrent ? 1 : 0.55)
                            .frame(width: 40, height: 44)
                            .background(isCurrent ? VerbaColor.surfaceSoft : .clear, in: RoundedRectangle(cornerRadius: 8))
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel(L10n.text(section.title))
                    .accessibilityAddTraits(isCurrent ? .isSelected : [])
                }
            }
        }
        .padding(.top, 4)
    }

    private var currentSectionKey: String? {
        guard let topLine, let line = lines.first(where: { $0.id == topLine }) else { return sections.first?.key }
        return line.sectionKey
    }

    @ViewBuilder
    private func lineView(_ line: Line) -> some View {
        if let title = line.title {
            Text(L10n.text(title).uppercased())
                .font(.system(size: 11, weight: .bold))
                .foregroundStyle(VerbaColor.muted)
                .padding(.horizontal, 2)
                .padding(.top, 10)
                .padding(.bottom, 2)
                .frame(maxWidth: .infinity, alignment: .leading)
        } else {
            HStack(spacing: 0) {
                ForEach(line.cells, id: \.glyph) { cell in
                    Button {
                        pick(cell)
                    } label: {
                        VerbaEmojiGlyph(emoji: cell.glyph, side: 28, fontSize: 26)
                            .frame(maxWidth: .infinity, minHeight: 44)
                            .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel(Text(verbatim: cell.label))
                }
                ForEach(line.cells.count..<Self.columns, id: \.self) { _ in
                    Color.clear.frame(maxWidth: .infinity, minHeight: 44)
                }
            }
        }
    }

    private func pick(_ cell: Cell) {
        settings.rememberEmoji(cell.glyph)
        onPick(cell.glyph)
    }

    private func cell(_ entry: VerbaEmojiEntry) -> Cell {
        Cell(glyph: entry.withTone(tone), label: entry.name, baseForm: entry.emoji)
    }

    private var customCells: [Cell] {
        guard offersCustom else { return [] }
        return VerbaCustomEmoji.names.map { name in
            let code = VerbaCustomEmoji.code(of: name)
            return Cell(glyph: code, label: name, baseForm: code)
        }
    }

    private func cells(of emojis: [String]) -> [Cell] {
        emojis.compactMap { emoji in
            if let found = VerbaEmojiCatalogue.lookUp(emoji) {
                return cell(found.entry)
            }
            return customCells.first { $0.glyph == emoji }
        }
    }

    private var sections: [Section] {
        let recent = cells(of: settings.recentEmoji)
        let first = recent.isEmpty
            ? Section(key: "recent", title: "Often used", icon: "🕘", cells: cells(of: VerbaEmojiCatalogue.oftenUsed))
            : Section(key: "recent", title: "Recently used", icon: "🕘", cells: recent)
        let custom = Section(key: "custom", title: "Custom", icon: "✨", cells: customCells)
        let groups = VerbaEmojiCatalogue.categories.map { category in
            Section(key: "\(category.id)", title: category.title, icon: category.icon, cells: VerbaEmojiCatalogue.inCategory(category.id).map(cell))
        }
        return ([first, custom] + groups).filter { !$0.cells.isEmpty }
    }

    private var results: [Cell] {
        let text = filter.trimmingCharacters(in: .whitespaces)
        if VerbaEmojiCatalogue.isSearchWords(text) {
            let wanted = text.lowercased().trimmingCharacters(in: CharacterSet(charactersIn: ":"))
            let custom = customCells.filter { !wanted.isEmpty && $0.label.contains(wanted) }
            return custom + VerbaEmojiCatalogue.find(text).map(cell)
        }
        if let found = VerbaEmojiCatalogue.lookUp(text) {
            return [cell(found.entry)]
        }
        return VerbaPickerItems.firstEmoji(in: text).map { [Cell(glyph: $0, label: $0, baseForm: $0)] } ?? []
    }

    private var lines: [Line] {
        let listed = isSearching ? [Section(key: "results", title: "Results", icon: "", cells: results)].filter { !$0.cells.isEmpty } : sections
        return listed.flatMap { section in
            let heading = Line(id: "\(section.key)-heading", sectionKey: section.key, title: section.title, cells: [])
            let rows = stride(from: 0, to: section.cells.count, by: Self.columns).map { start in
                Line(id: "\(section.key)-\(start)", sectionKey: section.key, title: nil, cells: Array(section.cells[start..<min(start + Self.columns, section.cells.count)]))
            }
            return [heading] + rows
        }
    }
}

struct VerbaGifPickerSheet: View {
    let onPick: (VerbaGif) -> Void
    @State private var query = ""
    @State private var gifs: [VerbaGif] = []
    @State private var nextPage: Int?
    @State private var isLoading = false
    @State private var problem: String?

    var body: some View {
        VerbaSheet {
            TextField("", text: $query, prompt: Text("Search GIFs").foregroundStyle(VerbaColor.faint))
                .font(.system(size: 14))
                .textInputAutocapitalization(.never)
                .autocorrectionDisabled()
                .padding(.horizontal, 10)
                .frame(height: 44)
                .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 6))
                .accessibilityIdentifier("verba.gif.search")
                .padding(.bottom, 8)
            if let problem {
                VerbaLoadProblem(message: problem) {
                    Task { await load(reset: true) }
                }
            } else if gifs.isEmpty && isLoading {
                ProgressView().frame(maxWidth: .infinity, minHeight: 80)
            } else if gifs.isEmpty {
                Text("No GIFs match.")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                    .frame(maxWidth: .infinity, minHeight: 80)
            }
            LazyVGrid(columns: Array(repeating: GridItem(.flexible(), spacing: 4), count: 3), spacing: 4) {
                ForEach(gifs) { gif in
                    Button {
                        onPick(gif)
                    } label: {
                        Color.clear
                            .aspectRatio(1, contentMode: .fit)
                            .overlay { VerbaRemoteImage(url: gif.previewURL) }
                            .clipShape(RoundedRectangle(cornerRadius: 6))
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel(L10n.text("Send GIF"))
                }
            }
            if nextPage != nil && !gifs.isEmpty {
                VerbaSecondaryButton(title: "Show more") {
                    Task { await load(reset: false) }
                }
                .disabled(isLoading)
                .frame(maxWidth: .infinity)
                .padding(.top, 8)
            }
        }
        .task(id: query) {
            try? await Task.sleep(for: .milliseconds(query.isEmpty ? 0 : 350))
            guard !Task.isCancelled else { return }
            await load(reset: true)
        }
    }

    private func load(reset: Bool) async {
        let page = reset ? 1 : (nextPage ?? 1)
        isLoading = true
        defer { isLoading = false }
        do {
            let answer = try await VerbaAPI().gifs(query: query.trimmingCharacters(in: .whitespaces), page: page)
            var found: [VerbaGif] = []
            if case .array(let rows) = answer["data"] ?? .null {
                found = rows.compactMap { row in
                    guard let url = row["url"]?.string else { return nil }
                    return VerbaGif(id: row["id"]?.string ?? row["id"]?.int.map(String.init) ?? url, previewURL: row["preview"]?.string ?? url, url: url)
                }
            }
            gifs = reset ? found : gifs + found.filter { gif in !gifs.contains { $0.id == gif.id } }
            nextPage = answer["next"]?.int
            problem = nil
        } catch where error.isCancellation {
            return
        } catch {
            if reset { problem = error.localizedDescription }
        }
    }
}

struct VerbaAttachSheet: View {
    let room: Int
    let onAttach: ([VerbaPendingFile], Int, Int, Bool) -> Void
    @State private var photos: [PhotosPickerItem] = []
    @State private var importsFile = false
    @State private var isLoading = false

    var body: some View {
        VerbaSheet(title: "Add photos or files") {
            PhotosPicker(selection: $photos, matching: .any(of: [.images, .videos])) {
                HStack(spacing: 14) {
                    Image(systemName: "photo.on.rectangle")
                        .font(.system(size: 17))
                        .foregroundStyle(VerbaColor.muted)
                        .frame(width: 24)
                    Text("Photo library")
                        .font(.system(size: 16))
                        .foregroundStyle(VerbaColor.text)
                    Spacer()
                }
                .frame(minHeight: 46)
                .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            VerbaSheetRow(systemImage: "doc", title: "Files") { importsFile = true }
            PasteButton(supportedContentTypes: VerbaPastedFiles.contentTypes) { providers in
                Task { @MainActor in await paste(providers) }
            }
            .labelStyle(.titleAndIcon)
            .buttonBorderShape(.roundedRectangle)
            .tint(VerbaColor.accent)
            .frame(maxWidth: .infinity, minHeight: 46, alignment: .leading)
            if isLoading {
                ProgressView()
                    .frame(maxWidth: .infinity, minHeight: 44)
            }
        }
        .disabled(isLoading)
        .onChange(of: photos) { _, items in
            guard !items.isEmpty else { return }
            isLoading = true
            Task {
                var files: [VerbaPendingFile] = []
                for (index, item) in items.prefix(max(0, room)).enumerated() {
                    if let file = await Self.pendingFile(item, number: index + 1) {
                        files.append(file)
                    }
                }
                isLoading = false
                onAttach(files, max(0, items.count - max(0, room)), min(items.count, max(0, room)) - files.count, false)
            }
        }
        .fileImporter(isPresented: $importsFile, allowedContentTypes: [.item], allowsMultipleSelection: true) { result in
            guard case .success(let urls) = result, !urls.isEmpty else { return }
            let files = urls.prefix(max(0, room)).compactMap { Self.pendingFile($0) }
            onAttach(files, max(0, urls.count - max(0, room)), min(urls.count, max(0, room)) - files.count, false)
        }
    }

    private func paste(_ providers: [NSItemProvider]) async {
        guard !providers.isEmpty else { return }
        isLoading = true
        var files: [VerbaPendingFile] = []
        for (index, provider) in providers.prefix(max(0, room)).enumerated() {
            if let file = await Self.pendingFile(provider, number: index + 1) {
                files.append(file)
            }
        }
        isLoading = false
        onAttach(files, max(0, providers.count - max(0, room)), min(providers.count, max(0, room)) - files.count, true)
    }

    private static func pendingFile(_ provider: NSItemProvider, number: Int) async -> VerbaPendingFile? {
        guard let type = VerbaPastedFiles.type(of: provider) else { return nil }
        if type.conforms(to: .image), !type.conforms(to: .gif) {
            guard let data = await VerbaPastedFiles.data(of: provider, as: type) else { return nil }
            let name = VerbaPastedFiles.pictureName(at: Date(), number: number)
            return VerbaPendingFile(attachment: .photo(label: name), upload: VerbaUploadFile(name: name, mimeType: "image/jpeg", data: jpeg(data)))
        }
        guard let copy = await VerbaPastedFiles.copy(of: provider, as: type) else { return nil }
        return pendingFile(copy, isTemporaryCopy: true)
    }

    private static func pendingFile(_ item: PhotosPickerItem, number: Int) async -> VerbaPendingFile? {
        if item.supportedContentTypes.contains(where: { $0.conforms(to: .movie) }) {
            guard let movie = try? await item.loadTransferable(type: VerbaPickedMovie.self) else { return nil }
            return pendingFile(movie.url, isTemporaryCopy: true)
        }
        guard let data = try? await item.loadTransferable(type: Data.self) else { return nil }
        let name = "photo-\(Int(Date().timeIntervalSince1970))\(number > 1 ? "-\(number)" : "").jpg"
        return VerbaPendingFile(attachment: .photo(label: name), upload: VerbaUploadFile(name: name, mimeType: "image/jpeg", data: jpeg(data)))
    }

    private static func jpeg(_ data: Data) -> Data {
        UIImage(data: data)?.jpegData(compressionQuality: 0.85) ?? data
    }

    private static func pendingFile(_ url: URL, isTemporaryCopy: Bool = false) -> VerbaPendingFile? {
        let isScoped = url.startAccessingSecurityScopedResource()
        defer {
            if isScoped { url.stopAccessingSecurityScopedResource() }
        }
        guard let copy = isTemporaryCopy ? url : VerbaPickedMovie.copyToTemporary(url) else { return nil }
        defer { try? FileManager.default.removeItem(at: copy.deletingLastPathComponent()) }
        guard let data = try? Data(contentsOf: copy, options: .alwaysMapped) else { return nil }
        let kind = url.pathExtension.isEmpty ? "FILE" : url.pathExtension.uppercased()
        let mimeType = UTType(filenameExtension: url.pathExtension)?.preferredMIMEType ?? "application/octet-stream"
        let isImage = mimeType.hasPrefix("image/")
        let attachment: VerbaAttachment = isImage ? .photo(label: url.lastPathComponent) : .file(name: url.lastPathComponent, kind: kind, size: ByteCountFormatter.string(fromByteCount: Int64(data.count), countStyle: .file))
        return VerbaPendingFile(attachment: attachment, upload: VerbaUploadFile(name: url.lastPathComponent, mimeType: mimeType, data: data))
    }
}

enum VerbaPastedFiles {
    static let contentTypes: [UTType] = [.image, .movie, .audio, .pdf, .spreadsheet, .presentation, .archive, .fileURL]

    static func type(of provider: NSItemProvider) -> UTType? {
        let types = provider.registeredContentTypes
        return types.first { $0.conforms(to: .image) } ?? types.first { type in contentTypes.contains { type.conforms(to: $0) } && type != .fileURL }
    }

    static func pictureName(at date: Date, number: Int) -> String {
        "pasted-\(Int(date.timeIntervalSince1970))\(number > 1 ? "-\(number)" : "").jpg"
    }

    static func fileName(suggested: String?, type: UTType) -> String {
        let base = suggested?.trimmingCharacters(in: .whitespacesAndNewlines).replacingOccurrences(of: "/", with: "-") ?? ""
        let name = base.isEmpty ? "pasted" : base
        guard let ext = type.preferredFilenameExtension, (name as NSString).pathExtension.isEmpty else { return name }
        return "\(name).\(ext)"
    }

    @MainActor static func data(of provider: NSItemProvider, as type: UTType) async -> Data? {
        await withCheckedContinuation { continuation in
            _ = provider.loadDataRepresentation(for: type) { @Sendable data, _ in
                continuation.resume(returning: data)
            }
        }
    }

    @MainActor static func copy(of provider: NSItemProvider, as type: UTType) async -> URL? {
        let name = fileName(suggested: provider.suggestedName, type: type)
        return await withCheckedContinuation { continuation in
            _ = provider.loadFileRepresentation(for: type, openInPlace: false) { @Sendable url, _, _ in
                guard let url else { return continuation.resume(returning: nil) }
                let folder = FileManager.default.temporaryDirectory.appendingPathComponent("verba-attachments", isDirectory: true).appendingPathComponent(UUID().uuidString, isDirectory: true)
                let copy = folder.appendingPathComponent(name)
                do {
                    try FileManager.default.createDirectory(at: folder, withIntermediateDirectories: true)
                    try FileManager.default.copyItem(at: url, to: copy)
                    continuation.resume(returning: copy)
                } catch {
                    continuation.resume(returning: nil)
                }
            }
        }
    }
}

struct VerbaPickedMovie: Transferable {
    let url: URL

    static var transferRepresentation: some TransferRepresentation {
        FileRepresentation(importedContentType: .movie) { received in
            guard let copy = copyToTemporary(received.file) else { throw CocoaError(.fileReadUnknown) }
            return VerbaPickedMovie(url: copy)
        }
    }

    static func copyToTemporary(_ url: URL) -> URL? {
        let folder = FileManager.default.temporaryDirectory.appendingPathComponent("verba-attachments", isDirectory: true)
        let copy = folder.appendingPathComponent(UUID().uuidString, isDirectory: true).appendingPathComponent(url.lastPathComponent)
        do {
            try FileManager.default.createDirectory(at: copy.deletingLastPathComponent(), withIntermediateDirectories: true)
            try FileManager.default.copyItem(at: url, to: copy)
            return copy
        } catch {
            return nil
        }
    }
}

struct VerbaFilePreview: View {
    let files: [VerbaPreviewFile]
    @State var index: Int
    let onClose: () -> Void
    @State private var zoom: CGFloat = 1
    @State private var pinch: CGFloat = 1
    @State private var offset: CGSize = .zero
    @State private var dragged: CGSize = .zero
    @State private var isDownloading = false
    @State private var downloadFailed = false
    @State private var sharedFile: VerbaSharedFile?
    @State private var isCopying = false
    @State private var copyNote: String?

    private static let zoomSteps: [CGFloat] = [0.5, 0.75, 1, 1.5, 2, 3, 4]
    private static let dim = Color.white.opacity(0.6)

    private var file: VerbaPreviewFile { files[index] }
    private var scale: CGFloat { min(max(zoom * pinch, 0.5), 4) }

    var body: some View {
        VStack(spacing: 0) {
            topBar
            zoomControl
            ZStack {
                content
                    .scaleEffect(scale)
                    .offset(x: offset.width + dragged.width, y: offset.height + dragged.height)
                    .gesture(dragGesture)
                    .simultaneousGesture(pinchGesture)
                    .onTapGesture(count: 2) { setZoom(zoom > 1 ? 1 : 2) }
                HStack {
                    if index > 0 {
                        stepButton("chevron.left", label: "Previous file") { show(index - 1) }
                    }
                    Spacer()
                    if index < files.count - 1 {
                        stepButton("chevron.right", label: "Next file") { show(index + 1) }
                    }
                }
                .padding(.horizontal, 8)
            }
            .frame(maxWidth: .infinity, maxHeight: .infinity)
            .clipped()
            Text(copyNote ?? (downloadFailed ? L10n.text("The file could not be downloaded.") : L10n.text("Pinch or double-tap to zoom, drag to pan. Swipe for the next file.")))
                .font(.system(size: 12))
                .foregroundStyle(Self.dim)
                .multilineTextAlignment(.center)
                .padding(.horizontal, 16)
                .padding(.bottom, 20)
        }
        .background(Color(hex: 0x0C0C10).ignoresSafeArea())
        .preferredColorScheme(.dark)
        .sheet(item: $sharedFile) { file in
            VerbaShareSheet(url: file.url)
        }
    }

    private func copyPicture() {
        guard let url = file.url, !isCopying else { return }
        isCopying = true
        copyNote = nil
        Task {
            copyNote = await VerbaImageCopy.copy(url) ? L10n.text("Image copied") : L10n.text("Could not copy the image")
            isCopying = false
        }
    }

    private func download() {
        guard let url = file.url, !isDownloading else { return }
        isDownloading = true
        downloadFailed = false
        let name = file.name
        Task {
            if let downloaded = await VerbaSharedFile.download(url, named: name) {
                sharedFile = downloaded
            } else {
                downloadFailed = true
            }
            isDownloading = false
        }
    }

    private var topBar: some View {
        HStack(spacing: 8) {
            VStack(alignment: .leading, spacing: 1) {
                Text(verbatim: file.name)
                    .font(.system(size: 14))
                    .foregroundStyle(.white)
                    .lineLimit(1)
                Text(verbatim: subtitle)
                    .font(.system(size: 12))
                    .foregroundStyle(Self.dim)
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            if file.isImage, file.url != nil {
                if isCopying {
                    ProgressView().tint(.white).frame(width: 44, height: 44)
                } else {
                    iconButton("doc.on.doc", label: "Copy image", action: copyPicture)
                }
            }
            if isDownloading {
                ProgressView().tint(.white).frame(width: 44, height: 44)
            } else if file.url != nil {
                iconButton("arrow.down.to.line", label: "Download", action: download)
            }
            iconButton("xmark", label: "Close", action: onClose)
        }
        .padding(.leading, 14)
        .padding(.trailing, 8)
        .padding(.vertical, 10)
    }

    private var subtitle: String {
        let kind = L10n.text(file.kind)
        let position = L10n.format("%lld of %lld", index + 1, files.count)
        return [kind, file.size, position].compactMap { $0 }.joined(separator: " · ")
    }

    private var zoomControl: some View {
        HStack(spacing: 0) {
            iconButton("minus.magnifyingglass", label: "Zoom out", size: 38) { stepZoom(by: -1) }
                .disabled(zoom <= Self.zoomSteps.first!)
            Text(verbatim: "\(Int((scale * 100).rounded()))%")
                .font(.system(size: 13).monospacedDigit())
                .foregroundStyle(.white)
                .frame(minWidth: 44)
            iconButton("plus.magnifyingglass", label: "Zoom in", size: 38) { stepZoom(by: 1) }
                .disabled(zoom >= Self.zoomSteps.last!)
        }
        .background(Color.white.opacity(0.08), in: RoundedRectangle(cornerRadius: 9))
    }

    @ViewBuilder
    private var content: some View {
        if file.isImage, let url = file.url {
            VerbaRemoteImage(url: url, contentMode: .fit)
                .id(url)
                .padding(16)
                .accessibilityLabel(Text(verbatim: file.name))
        } else {
            VStack(spacing: 12) {
                Text(verbatim: file.kind)
                    .font(.system(size: 22, weight: .heavy))
                    .foregroundStyle(.white)
                    .frame(width: 96, height: 96)
                    .background(Color(hex: 0xC2412D), in: RoundedRectangle(cornerRadius: 12))
                Text(verbatim: file.name)
                    .font(.system(size: 15, weight: .semibold))
                    .foregroundStyle(.white)
                    .multilineTextAlignment(.center)
            }
            .padding(16)
        }
    }

    private var dragGesture: some Gesture {
        DragGesture(minimumDistance: 10)
            .onChanged { value in
                if zoom > 1 {
                    dragged = value.translation
                }
            }
            .onEnded { value in
                if zoom > 1 {
                    offset.width += value.translation.width
                    offset.height += value.translation.height
                    dragged = .zero
                } else if value.translation.width < -60, index < files.count - 1 {
                    show(index + 1)
                } else if value.translation.width > 60, index > 0 {
                    show(index - 1)
                }
            }
    }

    private var pinchGesture: some Gesture {
        MagnifyGesture()
            .onChanged { value in pinch = value.magnification }
            .onEnded { value in
                zoom = min(max(zoom * value.magnification, 0.5), 4)
                pinch = 1
                if zoom <= 1 { offset = .zero }
            }
    }

    private func stepZoom(by direction: Int) {
        let next = direction > 0
            ? Self.zoomSteps.first { $0 > zoom + 0.01 }
            : Self.zoomSteps.last { $0 < zoom - 0.01 }
        if let next { setZoom(next) }
    }

    private func setZoom(_ value: CGFloat) {
        withAnimation(.easeOut(duration: 0.2)) {
            zoom = value
            if value <= 1 { offset = .zero }
        }
    }

    private func show(_ newIndex: Int) {
        withAnimation(.easeOut(duration: 0.2)) {
            index = newIndex
            zoom = 1
            offset = .zero
            downloadFailed = false
            copyNote = nil
        }
    }

    private func iconButton(_ systemImage: String, label: String, size: CGFloat = 44, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Image(systemName: systemImage)
                .font(.system(size: 16))
                .foregroundStyle(.white)
                .frame(width: size, height: size)
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(L10n.text(label))
    }

    private func stepButton(_ systemImage: String, label: String, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Image(systemName: systemImage)
                .font(.system(size: 16, weight: .semibold))
                .foregroundStyle(.white)
                .frame(width: 44, height: 44)
                .background(Color.white.opacity(0.12), in: Circle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(L10n.text(label))
    }
}
