import AVKit
import SwiftUI
import UIKit

enum VerbaVideo {
    static let playableExtensions: Set<String> = ["mp4", "m4v", "mov", "qt", "3gp", "3g2"]

    static func isVideo(name: String, kind: String) -> Bool {
        let fileExtension = (name as NSString).pathExtension.lowercased()
        return playableExtensions.contains(fileExtension) || kind.lowercased().hasPrefix("video/")
    }

    static func clock(_ seconds: Double) -> String {
        let whole = max(0, Int(seconds.rounded()))
        let hours = whole / 3600
        let minutes = (whole % 3600) / 60
        let rest = whole % 60
        return hours > 0 ? String(format: "%d:%02d:%02d", hours, minutes, rest) : String(format: "%d:%02d", minutes, rest)
    }

    static func asset(for link: String) -> AVURLAsset? {
        guard let endpoint = VerbaAPI.mobileEndpoint(for: link) else {
            return URL(string: link).map { AVURLAsset(url: $0) }
        }
        let request = APIClient.shared.makeRequest(for: endpoint)
        guard let url = request.url else { return nil }
        var headers = request.allHTTPHeaderFields ?? [:]
        headers["Accept"] = "*/*"
        return AVURLAsset(url: url, options: ["AVURLAssetHTTPHeaderFieldsKey": headers])
    }

    nonisolated static func preview(of link: String) async -> VerbaVideoPreview {
        guard let asset = asset(for: link) else { return VerbaVideoPreview() }
        var preview = VerbaVideoPreview()
        if let duration = try? await asset.load(.duration), duration.seconds.isFinite {
            preview.seconds = duration.seconds
        }
        let generator = AVAssetImageGenerator(asset: asset)
        generator.appliesPreferredTrackTransform = true
        generator.maximumSize = CGSize(width: 440, height: 440)
        if let frame = try? await generator.image(at: .zero).image {
            preview.poster = UIImage(cgImage: frame)
        }
        return preview
    }

    nonisolated static func isPlayable(_ link: String) async -> Bool {
        guard let asset = asset(for: link) else { return false }
        return (try? await asset.load(.isPlayable)) == true
    }
}

struct VerbaVideoPreview: Sendable {
    var poster: UIImage?
    var seconds: Double?
}

struct VerbaVideoTile: View {
    let url: String
    let name: String
    var size: String?
    @State private var poster: UIImage?
    @State private var seconds: Double?
    @State private var isPlaying = false

    var body: some View {
        Button {
            isPlaying = true
        } label: {
            VStack(alignment: .leading, spacing: 6) {
                ZStack {
                    Color.black
                    if let poster {
                        Image(uiImage: poster)
                            .resizable()
                            .aspectRatio(contentMode: .fill)
                    }
                    Image(systemName: "play.fill")
                        .font(.system(size: 22))
                        .foregroundStyle(VerbaColor.accent)
                        .frame(width: 48, height: 48)
                        .background(VerbaColor.accentSoft.opacity(0.9), in: Circle())
                }
                .frame(width: 196, height: 110)
                .clipShape(RoundedRectangle(cornerRadius: 8))
                .overlay(alignment: .bottomTrailing) {
                    if let seconds {
                        Text(verbatim: VerbaVideo.clock(seconds))
                            .font(.system(size: 11, weight: .semibold))
                            .foregroundStyle(.white)
                            .padding(.horizontal, 4)
                            .padding(.vertical, 1)
                            .background(Color.black.opacity(0.6), in: RoundedRectangle(cornerRadius: 4))
                            .padding(6)
                    }
                }
                HStack(spacing: 6) {
                    Text("Video")
                        .font(.system(size: 11, weight: .bold))
                        .foregroundStyle(VerbaColor.link)
                    Text(verbatim: name)
                        .font(.system(size: 13))
                        .foregroundStyle(VerbaColor.text)
                        .lineLimit(1)
                }
                if let size, !size.isEmpty {
                    Text(verbatim: size)
                        .font(.system(size: 11))
                        .foregroundStyle(VerbaColor.muted)
                }
            }
            .padding(12)
            .frame(width: 220, alignment: .leading)
            .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 12))
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(Text(verbatim: name))
        .accessibilityHint(Text(L10n.text("Play video")))
        .task(id: url) {
            await loadPreview()
        }
        .fullScreenCover(isPresented: $isPlaying) {
            VerbaVideoPlayerScreen(url: url, name: name) { isPlaying = false }
        }
    }

    private func loadPreview() async {
        let preview = await VerbaVideo.preview(of: url)
        poster = preview.poster
        seconds = preview.seconds
    }
}

struct VerbaVideoPlayerScreen: View {
    let url: String
    let name: String
    let onClose: () -> Void
    @State private var player: AVPlayer?
    @State private var hasFailed = false
    @State private var isDownloading = false
    @State private var sharedFile: VerbaSharedFile?

    var body: some View {
        ZStack(alignment: .topLeading) {
            Color.black.ignoresSafeArea()
            if hasFailed {
                VStack(spacing: 14) {
                    Text("This video could not be played")
                        .font(.system(size: 15, weight: .semibold))
                        .foregroundStyle(.white)
                        .multilineTextAlignment(.center)
                    Button {
                        openElsewhere()
                    } label: {
                        HStack(spacing: 6) {
                            if isDownloading {
                                ProgressView().tint(.white)
                            }
                            Text("Open in another app")
                        }
                        .font(.system(size: 15, weight: .bold))
                        .foregroundStyle(.white)
                        .padding(.horizontal, 16)
                        .frame(minHeight: 44)
                        .background(Color.white.opacity(0.15), in: RoundedRectangle(cornerRadius: 8))
                    }
                    .buttonStyle(.plain)
                    .disabled(isDownloading)
                }
                .padding(24)
                .frame(maxWidth: .infinity, maxHeight: .infinity)
            } else if let player {
                VideoPlayer(player: player)
                    .ignoresSafeArea()
            } else {
                ProgressView()
                    .tint(.white)
                    .frame(maxWidth: .infinity, maxHeight: .infinity)
            }
            Button(action: close) {
                Image(systemName: "xmark")
                    .font(.system(size: 16, weight: .bold))
                    .foregroundStyle(.white)
                    .frame(width: 44, height: 44)
                    .background(Color.black.opacity(0.5), in: Circle())
            }
            .buttonStyle(.plain)
            .padding(12)
            .accessibilityLabel(Text(L10n.text("Close video")))
        }
        .task {
            await start()
        }
        .onDisappear {
            player?.pause()
        }
        .sheet(item: $sharedFile) { file in
            VerbaShareSheet(url: file.url)
        }
    }

    private func start() async {
        guard await VerbaVideo.isPlayable(url), let asset = VerbaVideo.asset(for: url) else {
            hasFailed = true
            return
        }
        let item = AVPlayerItem(asset: asset)
        let playing = AVPlayer(playerItem: item)
        player = playing
        playing.play()
        while item.status == .unknown, !Task.isCancelled {
            try? await Task.sleep(for: .milliseconds(250))
        }
        if item.status == .failed {
            playing.pause()
            hasFailed = true
        }
    }

    private func openElsewhere() {
        isDownloading = true
        Task {
            sharedFile = await VerbaSharedFile.download(url, named: name)
            isDownloading = false
        }
    }

    private func close() {
        player?.pause()
        onClose()
    }
}
