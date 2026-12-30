import SwiftUI

struct ClockingOvertimeRequestSheet: View {
    static let shownFields = ["overtime_type_id", "requested_date", "requested_start_at", "requested_end_at", "requested_duration_minutes", "duration_hours", "reason"]

    let store: OvertimeStore
    let editing: OvertimeRequestResponse?
    let onClose: (OvertimeRequestResponse?) -> Void
    @State private var draft: OvertimeDraft
    @State private var error: OvertimeFormError?
    @State private var isSending = false

    init(store: OvertimeStore, editing: OvertimeRequestResponse?, onClose: @escaping (OvertimeRequestResponse?) -> Void) {
        self.store = store
        self.editing = editing
        self.onClose = onClose
        _draft = State(initialValue: editing.map { store.draft(for: $0) } ?? store.newDraft())
    }

    private var duration: Int { OvertimeCalculator.durationMinutes(start: draft.startMinutes, end: draft.endMinutes) }

    private var durationText: String {
        guard duration > 0 else { return L10n.text("Pick when you started and finished") }
        let length = OvertimeCalculator.durationLabel(duration)
        if OvertimeCalculator.endsNextDay(start: draft.startMinutes, end: draft.endMinutes) {
            return L10n.format("Duration %@ · ends the next day", length)
        }
        return L10n.format("Duration %@", length)
    }

    private var dateBinding: Binding<Date> {
        Binding(
            get: { ClockingMapper.parseDay(draft.date).map(Self.localDay(fromUTC:)) ?? Calendar.current.startOfDay(for: .now) },
            set: { draft.date = ClockingMapper.dayString($0, in: .current) }
        )
    }

    private func timeBinding(_ keyPath: WritableKeyPath<OvertimeDraft, Int>) -> Binding<Date> {
        Binding(
            get: { Calendar.current.date(byAdding: .minute, value: draft[keyPath: keyPath], to: Calendar.current.startOfDay(for: .now)) ?? .now },
            set: { value in
                let parts = Calendar.current.dateComponents([.hour, .minute], from: value)
                draft[keyPath: keyPath] = (parts.hour ?? 0) * 60 + (parts.minute ?? 0)
            }
        )
    }

    private static func localDay(fromUTC date: Date) -> Date {
        var utc = Calendar(identifier: .gregorian)
        utc.timeZone = TimeZone(identifier: "UTC")!
        let parts = utc.dateComponents([.year, .month, .day], from: date)
        return Calendar.current.date(from: parts) ?? date
    }

    var body: some View {
        SheetScaffold(title: editing == nil ? "New overtime request" : "Edit overtime request", subtitle: "Your manager approves it in Aiku") {
            SheetSectionLabel("Overtime type")
            VStack(spacing: 8) {
                ForEach(store.typeOptions, id: \.value) { option in
                    RadioCard(option.label, isSelected: draft.typeID == option.value) {
                        draft.typeID = option.value
                    }
                }
            }
            if store.typeOptions.isEmpty {
                HelperText("No overtime types are set up for your organisation.")
            }
            fieldError("overtime_type_id")
            VStack(spacing: 0) {
                DatePicker(L10n.text("Date worked"), selection: dateBinding, displayedComponents: .date)
                    .padding(.horizontal, 14)
                    .frame(minHeight: 52)
                RowDivider()
                DatePicker(L10n.text("Start time"), selection: timeBinding(\.startMinutes), displayedComponents: .hourAndMinute)
                    .padding(.horizontal, 14)
                    .frame(minHeight: 52)
                RowDivider()
                DatePicker(L10n.text("End time"), selection: timeBinding(\.endMinutes), displayedComponents: .hourAndMinute)
                    .padding(.horizontal, 14)
                    .frame(minHeight: 52)
            }
            .font(.aiku(15))
            .foregroundStyle(AikuColor.text)
            .tint(AikuColor.primary)
            .environment(\.locale, L10n.formatLocale)
            .cardSurface()
            fieldError("requested_date")
            fieldError("requested_start_at")
            Text(durationText)
                .font(.aiku(13))
                .foregroundStyle(AikuColor.text3)
            fieldError("requested_duration_minutes", "duration_hours", "requested_end_at")
            AikuTextArea("Reason", text: $draft.reason, placeholder: "Why did you work overtime?")
            fieldError("reason")
            if let message = error?.errors.alertMessage(shownFields: Self.shownFields) {
                InlineAlert(tone: .danger, title: "Can’t send this request", message: message)
            }
        } footer: {
            AikuButton(editing == nil ? "Submit request" : "Update request", icon: .next, isLoading: isSending) {
                isSending = true
                Task {
                    switch await store.submit(draft, editing: editing) {
                    case .success(let saved):
                        onClose(saved)
                    case .failure(let failure):
                        error = failure
                    }
                    isSending = false
                }
            }
            .accessibilityIdentifier("overtime.submit")
            AikuButton("Cancel", kind: .tertiary, size: .small) { onClose(nil) }
        }
    }

    @ViewBuilder
    private func fieldError(_ names: String...) -> some View {
        if let message = names.lazy.compactMap({ self.error?.errors.field($0) }).first {
            FieldError(message)
        }
    }
}
