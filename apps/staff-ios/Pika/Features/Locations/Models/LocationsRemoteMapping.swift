import Foundation

extension LocationsArea {
    @MainActor
    init(remote: MobileWarehouseArea) {
        self.init(
            remoteID: remote.id,
            code: remote.code,
            name: remote.name,
            pickingOrder: remote.pickingPosition.map { Int($0.rounded()) },
            locationCount: remote.numberLocations,
            emptyCount: remote.numberEmptyLocations,
            valueLabel: remote.stockValue > 0 ? L10n.format("stock value %@", LocationsFormat.money(remote.stockValue)) : ""
        )
    }
}

extension LocationsWarehouseSummary {
    init(remote: MobileLocationsOverview) {
        self.init(
            areaCount: remote.numberAreas,
            locationCount: remote.numberLocations,
            emptyCount: remote.numberLocationsEmpty,
            utilisationPercent: remote.utilisation.map { Int(($0 * 100).rounded()) },
            toRemoveNow: remote.emptyLocationsRemoval?.toRemove ?? 0,
            removedLastWeek: remote.emptyLocationsRemoval?.removedLast7Days ?? 0,
            stockValueLabel: InventoryMoney.label(remote.stockValue, currencyCode: remote.currencyCode)
        )
    }
}

extension LocationsAutoRemoval {
    init(remote: MobileEmptyLocationsRemoval) {
        self.init(
            isOn: remote.enabled,
            changedBy: remote.lastChange?.by,
            changedOn: remote.lastChange?.at.flatMap(LocationsFormat.isoDate),
            canEdit: remote.canEdit
        )
    }
}

extension LocationsEmptySlot {
    init(remote: MobileEmptyLocationSlot) {
        self.init(
            id: remote.id,
            skoReference: remote.code,
            name: remote.name ?? "",
            locationCode: remote.locationCode,
            removedOn: remote.date.flatMap(LocationsFormat.isoDate)
        )
    }
}

extension LocationsLocation {
    init(remote: MobileLocation) {
        var scopes = Set<LocationsScope>()
        if remote.allowStocks { scopes.insert(.stocks) }
        if remote.allowFulfilment { scopes.insert(.fulfilment) }
        if remote.allowDropshipping { scopes.insert(.dropshipping) }

        self.init(
            code: remote.code,
            areaCode: remote.area?.code ?? "–",
            status: LocationsStatus(rawValue: remote.status) ?? .operational,
            scopes: scopes,
            isGoodsOutGathering: remote.isGoodsOut,
            neverRemoveEmptySkos: remote.keepEmptyOrgStocks,
            maxWeightKg: remote.maxWeight,
            maxVolumeM3: remote.maxVolume,
            slots: (remote.orgStocks ?? []).map(LocationsSlot.init(remote:)),
            pallets: (remote.pallets ?? []).map(LocationsPallet.init(remote:)),
            auditedOn: remote.auditedAt.flatMap(LocationsFormat.isoDate),
            remote: LocationsRemoteSummary(
                id: remote.id,
                slotCount: remote.numberOrgStockSlots,
                emptySlotCount: remote.numberEmptyStockSlots,
                palletCount: remote.numberPallets,
                stockValue: remote.stockValue
            ),
            barcode: InventoryLive.nonEmpty(remote.barcode),
            lastAuditedOn: remote.lastAuditedAt.flatMap(LocationsFormat.isoDate)
        )
    }
}

extension LocationsSlot {
    init(remote: MobileLocation.OrgStock) {
        var roles = Set<LocationsPickingRole>()
        if remote.defaultWholesalePickingLocation { roles.insert(.wholesale) }
        if remote.defaultDropshippingPickingLocation { roles.insert(.dropshipping) }
        let quantity = remote.quantity.value
        let value = remote.value?.value ?? 0

        self.init(
            skoReference: remote.code,
            name: remote.name ?? "",
            quantity: quantity,
            type: LocationsSlotType(rawValue: remote.type) ?? .storing,
            roles: roles,
            minStock: remote.minStock?.value,
            maxStock: remote.maxStock?.value,
            replenishment: remote.replenishmentStock?.value,
            note: remote.notes ?? "",
            unitWeightKg: 0,
            unitVolumeM3: 0,
            unitValue: quantity > 0 ? value / quantity : 0,
            remoteOrgStockID: remote.id,
            remoteLinkID: remote.locationOrgStockId,
            remoteVersion: remote.version,
            quantityLabel: remote.quantityLabel,
            packedIn: remote.packedIn?.value,
            imageURL: InventoryLive.nonEmpty(remote.imageUrl),
            knownPickingLocations: [remote.pickingLocation, remote.pickingDropshippingLocation]
                .compactMap { $0 }
                .map { LocationsPlace(id: $0.id, code: $0.code) },
            pickingLocationCodes: [
                LocationsPickingRole.wholesale: remote.pickingLocation?.code,
                LocationsPickingRole.dropshipping: remote.pickingDropshippingLocation?.code,
            ].compactMapValues { $0 }
        )
    }
}

extension LocationsFormat {
    static func money(_ value: Double) -> String {
        value.formatted(.number.precision(.fractionLength(0)).locale(locale))
    }

    static func isoDate(_ text: String) -> Date? {
        ServerInstant.date(text)
    }
}

extension LocationsPallet {
    init(remote: MobileLocation.Pallet) {
        self.init(
            reference: remote.reference,
            customer: remote.customerName ?? remote.customerReference ?? "",
            state: remote.stateLabel ?? ""
        )
    }
}

extension LocationsMovement {
    init(remote: MobileLocationMovement) {
        self.init(
            id: remote.id,
            date: remote.date.flatMap(LocationsFormat.isoDate),
            typeLabel: remote.typeLabel ?? remote.type,
            reasonLabel: remote.reasonLabel,
            note: remote.note,
            skoReference: remote.orgStockCode ?? remote.orgStockName ?? "",
            quantity: remote.quantity?.value ?? 0,
            runningQuantity: remote.runningQuantity?.value ?? nil,
            userName: remote.userName
        )
    }
}
