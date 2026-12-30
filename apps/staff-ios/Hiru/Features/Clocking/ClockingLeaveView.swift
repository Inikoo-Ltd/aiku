import SwiftUI

struct ClockingLeaveView: View {
    @Environment(ToastCenter.self) private var toasts
    @Environment(Session.self) private var session
    @State private var store = LeaveStore.shared
    @State private var isAdjusting = false
    @State private var isRequesting = false
    @State private var replacingCertificate: LeaveResponse?

    var body: some View {
        AppScreen(title: "Leave", kicker: ClockingModuleText.kicker(ClockingStore.shared.organisationName ?? session.profile.organisation)) {
            ClockingSectionTabs(current: .leave) { isAdjusting = true }
        } content: {
            if let error = store.loadError {
                InlineAlert(tone: .danger, title: "Couldn’t load leave", problem: error) {
                    LinkButton("Try again", size: 13) { Task { await store.load() } }
                }
            }
            if !store.hasLoaded {
                SkeletonRow().cardSurface()
                SkeletonRow().cardSurface()
            } else {
                balanceCard
                monthCards
                AikuButton("Request leave", icon: .plus) { isRequesting = true }
                    .accessibilityIdentifier("leave.request")
                section("Waiting for approval", store.pending)
                section("Upcoming", store.upcoming)
                if store.leaves.isEmpty {
                    EmptyState(icon: .history, title: "No leave yet", message: "Your leave requests and approved leave show here.")
                }
                section("Past", store.past)
                HrLoadMoreFooter(pagination: store.pagination, problem: store.moreError) { await store.loadMore() }
                if !store.upcomingHolidays.isEmpty {
                    SectionHeading("Public holidays")
                    Card {
                        ForEach(Array(store.upcomingHolidays.prefix(6).enumerated()), id: \.offset) { index, holiday in
                            if index > 0 { RowDivider() }
                            KeyValueRow(LeaveCalculator.rangeLabel(start: holiday.date, end: nil), holiday.label ?? L10n.text("Holiday"))
                        }
                    }
                }
            }
        }
        .aikuSheet(isPresented: $isRequesting) {
            ClockingLeaveRequestSheet(store: store) { leave in
                isRequesting = false
                if let leave {
                    let isApproved = leave.status == LeaveStatus.approved.rawValue
                    toasts.show(isApproved ? "\(leave.typeLabel ?? L10n.text("Leave")) · \(L10n.text("Approved"))" : "Leave requested · your manager will check it")
                }
            }
        }
        .aikuSheet(item: $replacingCertificate) { leave in
            ClockingCertificateSheet(store: store, leave: leave) { didSave in
                replacingCertificate = nil
                if didSave {
                    toasts.show("Medical certificate replaced")
                }
            }
        }
        .aikuSheet(isPresented: $isAdjusting) {
            ClockingAdjustmentFlow { didRequest in
                isAdjusting = false
                if didRequest {
                    toasts.show("Adjustment requested · your manager will check it")
                }
            }
        }
        .task { await store.load() }
        .screenRefreshable { await store.load() }
    }

    @ViewBuilder
    private var balanceCard: some View {
        if let balance = store.balance {
            Card(padding: 14, spacing: 12) {
                VStack(alignment: .leading, spacing: 2) {
                    Text("Annual Leave")
                        .font(.aiku(13, .medium))
                        .foregroundStyle(AikuColor.text3)
                    Text(LeaveCalculator.daysNumber(store.remainingAfterSubmission ?? balance.annualRemaining))
                        .font(.aiku(28, .bold))
                        .foregroundStyle(AikuColor.text)
                    Text(LeaveCalculator.submittedLabel(submitted: store.submittedDays ?? 0, of: balance.annualDays))
                        .font(.aiku(12))
                        .foregroundStyle(AikuColor.text3)
                }
                .accessibilityElement(children: .combine)
                ProgressBar(value: balance.annualDays > 0 ? balance.annualUsed / balance.annualDays : 0)
                HStack(spacing: 8) {
                    stat(LeaveCalculator.daysLabel(balance.annualUsed), "Annual used")
                    stat(LeaveCalculator.daysLabel(balance.medicalUsed), "Medical")
                    stat(LeaveCalculator.daysLabel(balance.unpaidUsed), "Unpaid")
                }
            }
        }
    }

    @ViewBuilder
    private var monthCards: some View {
        if store.medicalDaysThisMonth != nil || store.unpaidDaysThisMonth != nil {
            HStack(spacing: 12) {
                monthCard("Medical", store.medicalDaysThisMonth ?? 0)
                monthCard("Unpaid", store.unpaidDaysThisMonth ?? 0)
            }
            .accessibilityIdentifier("leave.thisMonth")
        }
    }

    private func monthCard(_ label: String, _ days: Double) -> some View {
        VStack(alignment: .leading, spacing: 2) {
            Text(L10n.text(label))
                .font(.aiku(13))
                .foregroundStyle(AikuColor.text3)
            Text(LeaveCalculator.daysLabel(days))
                .font(.aiku(20, .bold))
                .foregroundStyle(AikuColor.text)
            Text("Days this month")
                .font(.aiku(12))
                .foregroundStyle(AikuColor.text4)
        }
        .padding(14)
        .frame(maxWidth: .infinity, alignment: .leading)
        .cardSurface()
        .accessibilityElement(children: .combine)
    }

    private func stat(_ value: String, _ label: String) -> some View {
        VStack(alignment: .leading, spacing: 2) {
            Text(value).font(.aiku(15, .bold)).foregroundStyle(AikuColor.text)
            Text(L10n.text(label)).font(.aiku(12)).foregroundStyle(AikuColor.text3)
        }
        .frame(maxWidth: .infinity, alignment: .leading)
    }

    @ViewBuilder
    private func section(_ title: String, _ leaves: [LeaveResponse]) -> some View {
        if !leaves.isEmpty {
            SectionHeading(title, detail: "\(leaves.count)")
            CardList(leaves) { leave in
                leaveRow(leave)
            }
        }
    }

    private func leaveRow(_ leave: LeaveResponse) -> some View {
        let status = leave.status.flatMap(LeaveStatus.init(rawValue:))
        return VStack(alignment: .leading, spacing: 6) {
            HStack(alignment: .center, spacing: 8) {
                Circle()
                    .fill(CalendarText.hexValue(leave.typeColorHex).map { Color(hex: $0) } ?? AikuColor.faint)
                    .frame(width: 10, height: 10)
                    .accessibilityHidden(true)
                Text(leave.typeLabel ?? leave.type ?? L10n.text("Leave"))
                    .font(.aiku(15, .bold))
                    .foregroundStyle(AikuColor.text)
                    .lineLimit(2)
                Spacer(minLength: 8)
                StatusChip(leave.statusLabel ?? leave.status?.capitalized ?? "", tone: status?.tone ?? .neutral)
            }
            requestLine("Dates", LeaveCalculator.rangeLabel(start: leave.startDate, end: leave.endDate))
            requestLine("Duration", L10n.text(leave.isHalfDayDuration ? "Half Day" : "Full Day"))
            if status == .approved {
                requestLine("Approval", L10n.text("Approved"))
            } else if let steps = leave.approvalTotalSteps, steps > 0 {
                requestLine("Approval", L10n.format("%lld of %lld", leave.approvalCompletedSteps ?? 0, steps))
            }
            if let reason = leave.reason, !reason.isEmpty {
                Text(reason)
                    .font(.aiku(13))
                    .foregroundStyle(AikuColor.text2)
            }
            if status == .rejected, let rejection = leave.rejectionReason, !rejection.isEmpty {
                Text(L10n.format("Rejected: %@", rejection))
                    .font(.aiku(13))
                    .foregroundStyle(AikuColor.dangerInk)
            }
            ClockingAttachmentList(attachments: leave.attachments ?? [])
            if store.canReplaceCertificate(leave) {
                Button {
                    replacingCertificate = leave
                } label: {
                    Text("Upload medical certificate")
                        .font(.aiku(13, .semibold))
                        .foregroundStyle(AikuColor.link)
                        .frame(minHeight: 36)
                }
                .buttonStyle(.plain)
                .accessibilityIdentifier("leave.certificate.\(leave.id)")
            }
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 12)
        .frame(maxWidth: .infinity, alignment: .leading)
        .accessibilityElement(children: .combine)
    }

    private func requestLine(_ label: String, _ value: String) -> some View {
        HStack(alignment: .firstTextBaseline, spacing: 12) {
            Text(L10n.text(label))
                .font(.aiku(13))
                .foregroundStyle(AikuColor.text3)
                .frame(width: 96, alignment: .leading)
            Text(value)
                .font(.aiku(14, .semibold))
                .foregroundStyle(AikuColor.text)
                .frame(maxWidth: .infinity, alignment: .leading)
        }
    }
}

struct ClockingLeaveRequestSheet: View {
    static let shownFields = ["type", "start_date", "end_date", "duration_days", "session", "reason", "attachments"]

    let store: LeaveStore
    let onClose: (LeaveResponse?) -> Void
    @State private var type: String?
    @State private var start = Calendar.current.startOfDay(for: .now)
    @State private var end = Calendar.current.startOfDay(for: .now)
    @State private var wantsHalfDay = false
    @State private var session = LeaveSession.morning
    @State private var reason = ""
    @State private var files: [UploadFile] = []
    @State private var error: LeaveFormError?
    @State private var isSending = false

    private var option: LeavesResponse.TypeOption? { store.typeOptions.first { $0.code == type } }
    private var isHalfDay: Bool { wantsHalfDay && store.offersHalfDay(option) }
    private var isSingleDay: Bool { isHalfDay || LeaveCalculator.isSingleDay(option) }
    private var startText: String { ClockingMapper.dayString(start, in: .current) }
    private var endText: String { isSingleDay ? startText : ClockingMapper.dayString(end, in: .current) }
    private var errors: HrFieldErrors? { error?.errors }
    private var earliest: Date { Calendar.current.startOfDay(for: .now) }
    private var latest: Date { ClockingAdjustmentSheet.date(from: store.latestLeaveDate) ?? earliest }

    var body: some View {
        SheetScaffold(title: "Request leave", subtitle: "Your manager approves it in Aiku") {
            SheetSectionLabel("Leave type")
            VStack(spacing: 8) {
                ForEach(store.typeOptions, id: \.code) { option in
                    RadioCard(option.label, subtitle: option.category?.capitalized, isSelected: type == option.code) {
                        type = option.code
                    }
                }
            }
            if !store.hasTypeOptions {
                HelperText("No leave types are set up for your organisation.")
            } else if let maximum = LeaveCalculator.maxDaysLabel(option) {
                HelperText(maximum)
            }
            fieldError("type")
            if store.offersHalfDay(option) {
                ToggleRow("Half day", isOn: $wantsHalfDay)
                    .cardSurface()
                    .accessibilityIdentifier("leave.halfDay")
            }
            if isHalfDay {
                SegmentedControl(options: [LeaveSession.morning, LeaveSession.afternoon], selection: $session) { $0.title }
                    .accessibilityIdentifier("leave.session")
                fieldError("session")
            }
            VStack(spacing: 0) {
                DatePicker(isSingleDay ? L10n.text("Date") : L10n.text("Start date"), selection: $start, in: earliest...max(latest, earliest), displayedComponents: .date)
                    .padding(.horizontal, 14)
                    .frame(minHeight: 52)
                if !isSingleDay {
                    RowDivider()
                    DatePicker(L10n.text("End date"), selection: $end, in: start...max(latest, start), displayedComponents: .date)
                        .padding(.horizontal, 14)
                        .frame(minHeight: 52)
                }
            }
            .font(.aiku(15))
            .foregroundStyle(AikuColor.text)
            .tint(AikuColor.primary)
            .environment(\.locale, L10n.formatLocale)
            .cardSurface()
            HelperText("Past days and public holidays can’t be chosen.")
            if isSingleDay {
                fieldError("start_date", "end_date")
            } else {
                fieldError("start_date")
                fieldError("end_date")
            }
            fieldError("duration_days")
            Text(L10n.format("%@ · weekends and public holidays are not counted", LeaveCalculator.daysLabel(LeaveCalculator.days(type: option, start: startText, end: endText, holidays: store.holidayDates, isHalfDay: isHalfDay))))
                .font(.aiku(13))
                .foregroundStyle(AikuColor.text3)
            AikuTextArea("Reason (optional)", text: $reason, placeholder: "Family event")
            fieldError("reason")
            if store.isMedical(type) {
                AttachmentPicker("Medical certificate", files: $files)
                fieldError("attachments")
            }
            if let message = errors?.alertMessage(shownFields: Self.shownFields) {
                InlineAlert(tone: .danger, title: "Can’t send this request", message: message)
            }
        } footer: {
            AikuButton("Request leave", icon: .next, isLoading: isSending) {
                isSending = true
                Task {
                    switch await store.request(type: type, start: startText, end: endText, reason: reason, isHalfDay: isHalfDay, session: session, attachments: files) {
                    case .success(let leave):
                        onClose(leave)
                    case .failure(let failure):
                        error = failure
                    }
                    isSending = false
                }
            }
            .accessibilityIdentifier("leave.submit")
            AikuButton("Cancel", kind: .tertiary, size: .small) { onClose(nil) }
        }
        .onChange(of: start) { _, newStart in
            if end < newStart { end = newStart }
        }
    }

    @ViewBuilder
    private func fieldError(_ names: String...) -> some View {
        if let message = names.lazy.compactMap({ self.errors?.field($0) }).first {
            FieldError(message)
        }
    }
}

struct ClockingCertificateSheet: View {
    let store: LeaveStore
    let leave: LeaveResponse
    let onClose: (Bool) -> Void
    @State private var files: [UploadFile] = []
    @State private var error: LeaveFormError?
    @State private var isSaving = false

    var body: some View {
        SheetScaffold(title: "Replace medical certificate", subtitle: "The files you upload replace the current ones.") {
            if !(leave.attachments ?? []).isEmpty {
                SheetSectionLabel("Current files")
                ClockingAttachmentList(attachments: leave.attachments ?? [])
            }
            AttachmentPicker("Medical certificate", files: $files)
            if let message = error?.errors.field("attachments") {
                FieldError(message)
            }
            if let message = error?.errors.alertMessage(shownFields: ["attachments"]) {
                InlineAlert(tone: .danger, title: "Couldn’t save the certificate", message: message)
            }
        } footer: {
            AikuButton("Save certificate", icon: .next, isLoading: isSaving) {
                isSaving = true
                Task {
                    error = await store.replaceCertificate(of: leave, with: files)
                    isSaving = false
                    if error == nil { onClose(true) }
                }
            }
            .accessibilityIdentifier("leave.certificate.save")
            AikuButton("Cancel", kind: .tertiary, size: .small) { onClose(false) }
        }
    }
}
