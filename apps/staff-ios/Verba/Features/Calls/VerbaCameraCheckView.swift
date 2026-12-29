import LiveKit
import SwiftUI
import UIKit

struct VerbaCameraCheckView: View {
    let check: VerbaCameraCheck
    @State private var preview = VerbaCameraPreview()
    @State private var isJoining = false
    private let calls = VerbaCallCenter.shared

    var body: some View {
        VStack(spacing: 0) {
            header
            ScrollView {
                VStack(alignment: .leading, spacing: 12) {
                    cameraView
                    if preview.backgroundFailed {
                        Text(L10n.text("Your background could not be applied. Choose No background effect, or join without camera."))
                            .font(.system(size: 13))
                            .foregroundStyle(VerbaColor.callRecording)
                            .fixedSize(horizontal: false, vertical: true)
                            .accessibilityIdentifier("verba.cameraCheck.backgroundFailed")
                    }
                    if preview.state == .on {
                        Button {
                            Task { await preview.switchCamera() }
                        } label: {
                            Label(L10n.text("Switch camera"), systemImage: "arrow.triangle.2.circlepath.camera")
                                .font(.system(size: 15, weight: .semibold))
                                .frame(maxWidth: .infinity, minHeight: 44)
                                .background(VerbaColor.callControl, in: RoundedRectangle(cornerRadius: 10))
                        }
                        .buttonStyle(.plain)
                        .accessibilityIdentifier("verba.cameraCheck.switchCamera")
                    }
                    Text(L10n.text("BACKGROUND"))
                        .font(.system(size: 11, weight: .bold))
                        .foregroundStyle(VerbaColor.muted)
                    VerbaCallBackgroundPicker()
                }
                .padding(16)
            }
            buttons
        }
        .foregroundStyle(VerbaColor.text)
        .background(VerbaColor.callBackground.ignoresSafeArea())
        .task { await preview.start(showing: calls.background, isFrontCamera: calls.isFrontCamera) }
        .onChange(of: calls.background.choice) { _, _ in
            preview.show(calls.background)
        }
        .onChange(of: calls.incoming?.ulid) { _, ulid in
            if let answering = check.answeringCallUlid, ulid != answering {
                close(withCamera: nil)
            }
        }
        .onDisappear {
            let preview = preview
            Task { await preview.stop() }
        }
    }

    private var header: some View {
        HStack {
            Text(L10n.text(check.title))
                .font(.system(size: 18, weight: .bold))
                .accessibilityAddTraits(.isHeader)
            Spacer()
            Button {
                close(withCamera: nil)
            } label: {
                Image(systemName: "xmark")
                    .font(.system(size: 16, weight: .semibold))
                    .frame(width: 44, height: 44)
            }
            .buttonStyle(.plain)
            .accessibilityLabel(L10n.text("Cancel"))
            .accessibilityIdentifier("verba.cameraCheck.cancel")
        }
        .padding(.leading, 16)
        .padding(.trailing, 6)
        .padding(.top, 8)
    }

    private var cameraView: some View {
        ZStack {
            RoundedRectangle(cornerRadius: 12).fill(VerbaColor.callStage)
            if let track = preview.track {
                SwiftUIVideoView(track, layoutMode: .fill, mirrorMode: preview.isFrontCamera ? .mirror : .off)
                    .clipShape(RoundedRectangle(cornerRadius: 12))
                    .accessibilityLabel(L10n.text("Your camera"))
            } else if preview.state == .starting {
                HStack(spacing: 8) {
                    ProgressView().tint(VerbaColor.muted)
                    Text(L10n.text("Starting your camera…"))
                }
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.muted)
            } else if let message = preview.state.message {
                VStack(spacing: 10) {
                    Image(systemName: "video.slash")
                        .font(.system(size: 28))
                        .accessibilityHidden(true)
                    Text(L10n.text(message))
                        .font(.system(size: 14))
                        .multilineTextAlignment(.center)
                        .fixedSize(horizontal: false, vertical: true)
                    permissionButton
                }
                .foregroundStyle(VerbaColor.muted)
                .padding(.horizontal, 24)
                .accessibilityElement(children: .contain)
                .accessibilityIdentifier("verba.cameraCheck.problem")
            }
        }
        .aspectRatio(3 / 4, contentMode: .fit)
        .frame(maxWidth: 320)
        .frame(maxWidth: .infinity)
    }

    @ViewBuilder
    private var permissionButton: some View {
        if preview.state == .notAsked {
            VerbaPrimaryButton(title: "Continue", isCompact: true) {
                Task { await preview.allowAndStart(showing: calls.background) }
            }
            .accessibilityIdentifier("verba.cameraCheck.allow")
        } else if preview.state == .blocked {
            VerbaPrimaryButton(title: "Open settings", isCompact: true) {
                if let url = URL(string: UIApplication.openSettingsURLString) {
                    UIApplication.shared.open(url)
                }
            }
            .accessibilityIdentifier("verba.cameraCheck.settings")
        }
    }

    private var buttons: some View {
        VStack(spacing: 10) {
            Button {
                close(withCamera: true)
            } label: {
                Label(L10n.text(check.isInCall ? "Turn camera on" : "Join with camera"), systemImage: "video.fill")
                    .font(.system(size: 15, weight: .bold))
                    .foregroundStyle(.white)
                    .frame(maxWidth: .infinity, minHeight: 48)
                    .background(VerbaColor.primary.opacity(canJoinWithCamera ? 1 : 0.35), in: RoundedRectangle(cornerRadius: 10))
            }
            .buttonStyle(.plain)
            .disabled(!canJoinWithCamera)
            .accessibilityIdentifier("verba.cameraCheck.joinWithCamera")
            Button {
                close(withCamera: check.isInCall ? nil : false)
            } label: {
                Label(L10n.text(check.isInCall ? "Cancel" : "Join without camera"), systemImage: check.isInCall ? "xmark" : "video.slash")
                    .font(.system(size: 15, weight: .semibold))
                    .frame(maxWidth: .infinity, minHeight: 48)
                    .background(VerbaColor.callControl, in: RoundedRectangle(cornerRadius: 10))
            }
            .buttonStyle(.plain)
            .disabled(isJoining)
            .accessibilityIdentifier("verba.cameraCheck.joinWithoutCamera")
        }
        .padding(16)
    }

    private var canJoinWithCamera: Bool {
        preview.state == .on && !preview.backgroundFailed && !isJoining
    }

    private func close(withCamera: Bool?) {
        guard !isJoining else { return }
        isJoining = true
        let preview = preview
        Task {
            await preview.stop()
            if withCamera == true {
                calls.isFrontCamera = preview.isFrontCamera
            }
            calls.finishCameraCheck(withCamera: withCamera)
        }
    }
}
