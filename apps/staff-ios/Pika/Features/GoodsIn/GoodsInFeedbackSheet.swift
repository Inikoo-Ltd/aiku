import SwiftUI

struct GoodsInFeedbackSheet: View {
    static let maxPhotoMegabytes = 20

    let feedback: MobileStockDeliveryFeedback
    let isWorking: Bool
    let problem: String?
    let errors: [String: String]
    let onSend: (GoodsInFeedbackBody) -> Void
    let onDismiss: () -> Void
    @State private var draft = GoodsInFeedbackDraft()

    private var ratingOption: MobileStockDeliveryFeedback.Rating? { feedback.option(for: draft.rating) }

    private var photoErrors: [String] {
        Set(errors.filter { $0.key.hasPrefix("photos") }.values).sorted()
    }

    private var otherProblem: String? {
        guard let problem else { return nil }
        let shown = [errors["rating"], errors["comment"]].compactMap { $0 } + photoErrors
        return shown.contains(problem) ? nil : problem
    }

    var body: some View {
        SheetScaffold(title: "Give delivery feedback", subtitle: feedback.recipientLine) {
            if feedback.itemsNoted > 0 {
                GoodsInHelper(L10n.format("%lld item notes go with it, each to the supplier of its line.", feedback.itemsNoted))
            }
            rating
            if !feedback.topicOptions.isEmpty {
                topics
            }
            comment
            photos
        } footer: {
            GoodsInSheetProblem(problem: otherProblem)
            AikuButton("Send feedback", icon: .next, isLoading: isWorking) {
                if let answer = draft.body(for: feedback) { onSend(answer) }
            }
            .disabled(!draft.canSend || isWorking)
            .accessibilityIdentifier("goodsIn.feedback.send")
            AikuButton("Cancel", kind: .tertiary, action: onDismiss)
        }
    }

    private var rating: some View {
        VStack(alignment: .leading, spacing: 6) {
            FieldLabel("How did it arrive?")
            HStack(spacing: 4) {
                ForEach(1...MobileStockDeliveryFeedback.highestRating, id: \.self) { star in
                    Button {
                        draft.rate(star, in: feedback)
                    } label: {
                        Image(systemName: star <= (draft.rating ?? 0) ? "star.fill" : "star")
                            .font(.system(size: 28))
                            .foregroundStyle(star <= (draft.rating ?? 0) ? AikuColor.warn : AikuColor.borderStrong)
                            .frame(width: 44, height: 44)
                            .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel(starLabel(star))
                    .accessibilityAddTraits(star == draft.rating ? .isSelected : [])
                    .accessibilityIdentifier("goodsIn.feedback.star.\(star)")
                }
            }
            Text(L10n.text(ratingOption?.label ?? "Choose from 1 to 5 stars"))
                .font(.aiku(14, ratingOption == nil ? .regular : .semibold))
                .foregroundStyle(ratingOption == nil ? AikuColor.text4 : AikuColor.text)
                .fixedSize(horizontal: false, vertical: true)
                .accessibilityIdentifier("goodsIn.feedback.ratingLabel")
            if let error = errors["rating"] {
                FieldError(error)
            }
        }
    }

    private func starLabel(_ star: Int) -> String {
        let count = L10n.format("%lld of %lld", star, MobileStockDeliveryFeedback.highestRating)
        guard let label = feedback.option(for: star)?.label, !label.isEmpty else { return count }
        return count + ", " + label
    }

    private var topics: some View {
        VStack(alignment: .leading, spacing: 6) {
            FieldLabel("What is it about? (optional)")
            FlowLayout(spacing: 8, lineSpacing: 8) {
                ForEach(feedback.topicOptions, id: \.key) { topic in
                    FilterChip(topic.label.isEmpty ? topic.key : topic.label, isSelected: draft.topics.contains(topic.key)) {
                        draft.toggle(topic: topic.key)
                    }
                    .frame(minHeight: 44)
                    .accessibilityIdentifier("goodsIn.feedback.topic.\(topic.key)")
                }
            }
        }
    }

    private var comment: some View {
        VStack(alignment: .leading, spacing: 6) {
            AikuTextArea(
                feedback.recipient?.isAgent == true ? "Comment for the agent" : "Comment for the supplier",
                text: $draft.comment,
                placeholder: ratingOption?.placeholder ?? ""
            )
            .accessibilityIdentifier("goodsIn.feedback.comment")
            if let error = errors["comment"] {
                FieldError(error)
            }
        }
    }

    private var photos: some View {
        VStack(alignment: .leading, spacing: 6) {
            AttachmentPicker(
                L10n.format("Photos (optional, up to %lld)", feedback.maxPhotos),
                files: $draft.photos,
                limits: UploadLimits(maxCount: feedback.maxPhotos, maxMegabytes: Self.maxPhotoMegabytes)
            )
            ForEach(photoErrors, id: \.self) { error in
                FieldError(error)
            }
        }
    }
}

struct GoodsInSentFeedbackCard: View {
    let feedback: MobileStockDeliveryFeedback

    var body: some View {
        Card(padding: 14, spacing: 8) {
            HStack(spacing: 8) {
                Text(L10n.text("Delivery feedback"))
                    .font(.aiku(13, .bold))
                    .foregroundStyle(AikuColor.text)
                    .frame(maxWidth: .infinity, alignment: .leading)
                if let sentAt = GoodsInText.moment(feedback.sentAt) {
                    Text(verbatim: sentAt)
                        .font(.aiku(12))
                        .foregroundStyle(AikuColor.text4)
                }
            }
            if let rating = feedback.rating {
                HStack(spacing: 4) {
                    ForEach(1...MobileStockDeliveryFeedback.highestRating, id: \.self) { star in
                        Image(systemName: star <= rating ? "star.fill" : "star")
                            .font(.system(size: 16))
                            .foregroundStyle(star <= rating ? AikuColor.warn : AikuColor.borderStrong)
                    }
                }
                .accessibilityElement(children: .ignore)
                .accessibilityLabel(L10n.format("%lld of %lld", rating, MobileStockDeliveryFeedback.highestRating))
            }
            if let label = feedback.option(for: feedback.rating)?.label, !label.isEmpty {
                Text(verbatim: label)
                    .font(.aiku(14, .semibold))
                    .foregroundStyle(AikuColor.text)
            }
            if !feedback.topics.isEmpty {
                FlowLayout(spacing: 8, lineSpacing: 6) {
                    ForEach(feedback.topicLabels, id: \.self) { topic in
                        StatusChip(topic)
                    }
                }
            }
            if let comment = feedback.comment?.trimmingCharacters(in: .whitespacesAndNewlines), !comment.isEmpty {
                Text(verbatim: comment)
                    .font(.aiku(14))
                    .foregroundStyle(AikuColor.text2)
                    .fixedSize(horizontal: false, vertical: true)
            }
        }
        .accessibilityIdentifier("goodsIn.feedback.sent")
    }
}
