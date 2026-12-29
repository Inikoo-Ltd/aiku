import CoreLocation
import Foundation

enum LocationError: Error, Equatable {
    case denied
    case unavailable
    case notFound
}

enum LocationPermission: Equatable, Sendable {
    case allowed
    case undetermined
    case denied
}

@MainActor
final class LocationProvider: NSObject, CLLocationManagerDelegate {
    static let shared = LocationProvider()
    nonisolated static let recentFixSeconds: TimeInterval = 120
    nonisolated static let timeoutSeconds: Double = 20

    private let manager = CLLocationManager()
    private var authorizationContinuation: CheckedContinuation<CLAuthorizationStatus, Never>?
    private var locationContinuation: CheckedContinuation<CLLocation, Error>?
    private var timeoutTask: Task<Void, Never>?

    override init() {
        super.init()
        manager.delegate = self
        manager.desiredAccuracy = kCLLocationAccuracyNearestTenMeters
    }

    var permission: LocationPermission {
        switch manager.authorizationStatus {
        case .authorizedWhenInUse, .authorizedAlways: .allowed
        case .notDetermined: .undetermined
        default: .denied
        }
    }

    func currentCoordinate() async throws -> ClockingCoordinate {
        let status = await authorization()
        guard status == .authorizedWhenInUse || status == .authorizedAlways else {
            throw LocationError.denied
        }
        guard await Self.servicesEnabled() else {
            throw LocationError.unavailable
        }
        if let recent = manager.location, Self.isRecent(recent.timestamp, now: .now) {
            return Self.coordinate(of: recent)
        }
        let location = try await withCheckedThrowingContinuation { continuation in
            locationContinuation?.resume(throwing: LocationError.notFound)
            locationContinuation = continuation
            manager.requestLocation()
            timeoutTask?.cancel()
            timeoutTask = Task { [weak self] in
                try? await Task.sleep(for: .seconds(Self.timeoutSeconds))
                guard !Task.isCancelled else { return }
                self?.finish(.failure(LocationError.notFound))
            }
        }
        return Self.coordinate(of: location)
    }

    nonisolated static func isRecent(_ timestamp: Date, now: Date) -> Bool {
        now.timeIntervalSince(timestamp) <= recentFixSeconds
    }

    private static func coordinate(of location: CLLocation) -> ClockingCoordinate {
        ClockingCoordinate(
            latitude: location.coordinate.latitude,
            longitude: location.coordinate.longitude,
            accuracyMeters: location.horizontalAccuracy >= 0 ? Int(location.horizontalAccuracy.rounded()) : nil
        )
    }

    private func finish(_ result: Result<CLLocation, Error>) {
        timeoutTask?.cancel()
        timeoutTask = nil
        locationContinuation?.resume(with: result)
        locationContinuation = nil
    }

    private func authorization() async -> CLAuthorizationStatus {
        let status = manager.authorizationStatus
        guard status == .notDetermined else { return status }
        return await withCheckedContinuation { continuation in
            authorizationContinuation = continuation
            manager.requestWhenInUseAuthorization()
        }
    }

    nonisolated func locationManagerDidChangeAuthorization(_ manager: CLLocationManager) {
        let status = manager.authorizationStatus
        Task { @MainActor in
            guard status != .notDetermined else { return }
            authorizationContinuation?.resume(returning: status)
            authorizationContinuation = nil
        }
    }

    nonisolated func locationManager(_ manager: CLLocationManager, didUpdateLocations locations: [CLLocation]) {
        guard let location = locations.last else { return }
        Task { @MainActor in
            finish(.success(location))
        }
    }

    nonisolated func locationManager(_ manager: CLLocationManager, didFailWithError error: Error) {
        Task { @MainActor in
            finish(.failure(LocationError.notFound))
        }
    }

    private nonisolated static func servicesEnabled() async -> Bool {
        await Task.detached { CLLocationManager.locationServicesEnabled() }.value
    }
}
