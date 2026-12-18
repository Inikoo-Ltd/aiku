import SwiftUI

struct VerbaChatTask: Hashable, Sendable {
    let reference: String
    var isOpen = true
    var statusLabel: String?
    var description: String?
    var recordLabel: String?
    var recordURL: URL?
}

struct VerbaOpsContextStrip: View {
    let label: String
    let url: URL?
    let task: VerbaChatTask?
    @Environment(\.openURL) private var openURL
    @State private var showsDescription = false

    var body: some View {
        VStack(alignment: .leading, spacing: 0) {
            HStack(spacing: 8) {
                if let url {
                    Button {
                        openURL(url)
                    } label: {
                        Label {
                            Text(verbatim: label).lineLimit(1)
                        } icon: {
                            Image(systemName: "arrow.up.right.square")
                        }
                        .font(.system(size: 13, weight: .semibold))
                        .foregroundStyle(VerbaColor.link)
                        .frame(minHeight: 36)
                        .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                    .accessibilityIdentifier("verba.ops.context")
                }
                if let status = task?.statusLabel {
                    Text(verbatim: status)
                        .font(.system(size: 12, weight: .semibold))
                        .foregroundStyle(VerbaColor.textSoft)
                        .padding(.horizontal, 8)
                        .padding(.vertical, 2)
                        .background(VerbaColor.canvas, in: Capsule())
                }
                Spacer(minLength: 0)
            }
            .padding(.horizontal, 12)
            if let task, task.description?.isEmpty == false || task.recordLabel != nil {
                Button {
                    showsDescription.toggle()
                } label: {
                    HStack(spacing: 6) {
                        Image(systemName: "chevron.right")
                            .font(.system(size: 10, weight: .bold))
                            .rotationEffect(.degrees(showsDescription ? 90 : 0))
                        Text("Description")
                            .font(.system(size: 12, weight: .semibold))
                            .foregroundStyle(VerbaColor.text)
                        if !showsDescription {
                            Text(verbatim: task.description?.isEmpty == false ? task.description ?? "" : task.recordLabel ?? "")
                                .font(.system(size: 12))
                                .lineLimit(1)
                        }
                        Spacer(minLength: 0)
                    }
                    .foregroundStyle(VerbaColor.muted)
                    .padding(.horizontal, 12)
                    .frame(minHeight: 32)
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityIdentifier("verba.ops.description")
                if showsDescription {
                    VStack(alignment: .leading, spacing: 6) {
                        if let description = task.description, !description.isEmpty {
                            ViewThatFits(in: .vertical) {
                                descriptionText(description)
                                ScrollView {
                                    descriptionText(description)
                                }
                            }
                            .frame(maxHeight: 140)
                        }
                        HStack(spacing: 14) {
                            if let recordLabel = task.recordLabel {
                                link(recordLabel, systemImage: "link", url: task.recordURL)
                            }
                            if let url {
                                link(L10n.format("Open %@", task.reference), systemImage: "arrow.up.right.square", url: url)
                            }
                        }
                    }
                    .padding(.horizontal, 28)
                    .padding(.bottom, 8)
                }
            }
            if let task, !task.isOpen {
                Text(verbatim: L10n.format("%@ is %@", task.reference, (task.statusLabel ?? L10n.text("closed")).lowercased()))
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.textSoft)
                    .padding(.horizontal, 12)
                    .frame(maxWidth: .infinity, minHeight: 30, alignment: .leading)
                    .background(VerbaColor.canvas)
            }
        }
        .background(VerbaColor.surface)
        .overlay(alignment: .bottom) {
            Rectangle().fill(VerbaColor.line).frame(height: 1)
        }
    }

    private func descriptionText(_ description: String) -> some View {
        Text(verbatim: description)
            .font(.system(size: 13))
            .foregroundStyle(VerbaColor.text)
            .fixedSize(horizontal: false, vertical: true)
            .frame(maxWidth: .infinity, alignment: .leading)
    }

    @ViewBuilder
    private func link(_ title: String, systemImage: String, url: URL?) -> some View {
        let label = Label {
            Text(verbatim: title).lineLimit(1)
        } icon: {
            Image(systemName: systemImage)
        }
        .font(.system(size: 12, weight: .semibold))
        if let url {
            Button {
                openURL(url)
            } label: {
                label.foregroundStyle(VerbaColor.link).frame(minHeight: 32).contentShape(Rectangle())
            }
            .buttonStyle(.plain)
        } else {
            label.foregroundStyle(VerbaColor.muted).frame(minHeight: 32)
        }
    }
}
