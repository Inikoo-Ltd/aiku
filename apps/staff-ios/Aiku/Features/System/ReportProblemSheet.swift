import SwiftUI

struct ReportProblemSheet: View {
    let onClose: () -> Void
    @Environment(\.apiClient) private var apiClient
    @Environment(ToastCenter.self) private var toasts: ToastCenter?
    @State private var form: ProblemReportForm
    private let warehouseStore = WarehouseStore.shared

    init(context: ProblemReportContext, onClose: @escaping () -> Void) {
        self.onClose = onClose
        _form = State(initialValue: ProblemReportForm(
            context: context,
            screen: LastScreenStore.shared.screenName,
            supportReference: SupportReferences.shared.recent()
        ))
    }

    var body: some View {
        SheetScaffold(title: "Report a problem", subtitle: "Goes to the Aiku team as a help ticket") {
            FlowLayout(spacing: 8, lineSpacing: 8) {
                ForEach(ProblemCategory.allCases, id: \.self) { category in
                    FilterChip(category.title, isSelected: form.category == category) {
                        form.category = category
                    }
                    .frame(minHeight: 44)
                    .accessibilityIdentifier("report.category.\(category.rawValue)")
                }
            }
            AikuTextArea("What happened?", text: $form.details)
                .accessibilityIdentifier("report.details")
            AttachmentPicker("Photos (optional)", files: $form.images)
            addedAutomatically
            if let problem = form.problem {
                FieldError(problem)
                    .accessibilityIdentifier("report.problem")
            }
        } footer: {
            AikuButton("Send report", icon: .next, isLoading: form.isSending) {
                Task { await send() }
            }
            .disabled(form.isSending)
            .accessibilityIdentifier("report.send")
            AikuButton("Cancel", kind: .tertiary, action: onClose)
        }
    }

    private var addedAutomatically: some View {
        VStack(alignment: .leading, spacing: 6) {
            Text("Added automatically")
                .font(.aiku(12, .bold))
                .foregroundStyle(AikuColor.text2)
            Text("Screen, warehouse, error code, support reference and app version")
                .font(.aiku(12))
                .foregroundStyle(AikuColor.text3)
            if let added = form.addedText {
                Text(verbatim: added)
                    .font(.aiku(12))
                    .monospaced()
                    .foregroundStyle(AikuColor.text3)
            }
        }
        .padding(12)
        .frame(maxWidth: .infinity, alignment: .leading)
        .background(AikuColor.surface2, in: RoundedRectangle(cornerRadius: 8))
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(AikuColor.border))
    }

    private func send() async {
        guard let reference = await form.send(warehouseID: warehouseStore.selectedID, using: apiClient.reportProblem) else { return }
        onClose()
        toasts?.show(L10n.format("Report sent as %@", reference))
    }
}

extension View {
    func reportProblemSheet(_ context: Binding<ProblemReportContext?>) -> some View {
        aikuSheet(item: context) { opened in
            ReportProblemSheet(context: opened) { context.wrappedValue = nil }
        }
    }
}
