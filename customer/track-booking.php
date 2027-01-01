<?php
/**
 * Live Provider Tracking & Booking Progress Timeline
 * HomeServices Booking Marketplace
 *
 * Dual-Mode Map Engine:
 * - Uses Google Maps JS API + DirectionsService when GOOGLE_MAPS_API_KEY is configured.
 * - Falls back automatically to free Leaflet + OpenStreetMap + OSRM road routing when no key is set.
 */

require_once __DIR__ . '/../config/config.php';
require_once INCLUDES_PATH . '/location_db_setup.php';

requireLogin();
ensureLocationsTableExists();

$bookingId = (int)($_GET['id'] ?? 0);
if ($bookingId <= 0) {
    setFlash('warning', 'Please choose a booking to track.');
    redirect('customer/bookings.php');
}

$currentUserId = currentUserId();
$currentRole = currentUserRole();
$booking = null;

try {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT
            b.*,
            s.title AS service_title,
            s.duration_mins,
            s.image AS service_image,
            c.name AS category_name,
            pu.name AS provider_name,
            pu.phone AS provider_phone,
            pp.business_name,
            pp.experience_years,
            pp.rating_avg,
            pp.rating_count,
            pp.city AS provider_city,
            pp.latitude AS provider_base_lat,
            pp.longitude AS provider_base_lng,
            a.address_line1,
            a.address_line2,
            a.city AS customer_city,
            a.postal_code AS customer_pincode,
            a.latitude AS addr_lat,
            a.longitude AS addr_lng
        FROM bookings b
        JOIN services s ON s.id = b.service_id
        JOIN categories c ON c.id = s.category_id
        JOIN users pu ON pu.id = b.provider_id
        LEFT JOIN provider_profiles pp ON pp.user_id = pu.id
        LEFT JOIN addresses a ON a.id = b.address_id
        WHERE b.id = ?
        LIMIT 1
    ");
    $stmt->execute([$bookingId]);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$booking) {
        setFlash('danger', 'Booking not found.');
        redirect('customer/bookings.php');
    }

    if ($currentRole !== ROLE_ADMIN && (int)$booking['customer_id'] !== $currentUserId && (int)$booking['provider_id'] !== $currentUserId) {
        setFlash('danger', 'You do not have permission to view this booking.');
        redirect('');
    }
} catch (Throwable $e) {
    setFlash('danger', safeExceptionMessage($e, 'TrackBooking', 'Unable to load booking tracking right now.'));
    redirect('customer/bookings.php');
}

$googleMapsKey = defined('GOOGLE_MAPS_API_KEY') ? trim((string)GOOGLE_MAPS_API_KEY) : '';
$useGoogleMaps = !empty($googleMapsKey);
$pageTitle = 'Track Booking #' . e($booking['booking_number']) . ' - HomeServices';

$fullAddress = trim(
    ($booking['address_line1'] ?? '')
    . (!empty($booking['address_line2']) ? ', ' . $booking['address_line2'] : '')
    . (!empty($booking['customer_city']) ? ', ' . $booking['customer_city'] : '')
    . (!empty($booking['customer_pincode']) ? ' - ' . $booking['customer_pincode'] : '')
);

require_once INCLUDES_PATH . '/header.php';
?>

<div class="dashboard-wrapper">
    <!-- Customer Sidebar -->
    <aside class="dashboard-sidebar">
        <div class="sidebar-role-card">
            <div class="sidebar-role-avatar">
                <i class="bi bi-geo-alt-fill"></i>
            </div>
            <div class="min-w-0">
                <div class="fw-bold text-navy small text-truncate"><?= e(currentUser()['name'] ?? 'Customer') ?></div>
                <div class="text-teal fw-semibold" style="font-size: 0.72rem;">Live Booking Tracker</div>
            </div>
        </div>

        <div class="sidebar-nav-title">Customer Menu</div>
        <a href="<?= url('customer/dashboard.php') ?>" class="sidebar-link">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>
        <a href="<?= url('customer/bookings.php') ?>" class="sidebar-link active">
            <i class="bi bi-receipt"></i> My Bookings
        </a>
        <a href="<?= url('customer/addresses.php') ?>" class="sidebar-link">
            <i class="bi bi-geo-alt"></i> Saved Addresses
        </a>
        <a href="<?= url('services.php') ?>" class="sidebar-link">
            <i class="bi bi-search"></i> Book a Service
        </a>

        <div class="sidebar-nav-title mt-4">Account</div>
        <a href="<?= url('logout.php') ?>" class="sidebar-link text-danger">
            <i class="bi bi-box-arrow-right"></i> Sign Out
        </a>
    </aside>

    <!-- Main Content -->
    <main class="dashboard-main">
        <!-- Header Card -->
        <div class="dashboard-page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="admin-console-badge-icon" style="background: linear-gradient(135deg, var(--hs-primary) 0%, var(--hs-primary-dark) 100%);">
                    <i class="bi bi-scooter"></i>
                </div>
                <div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <h3 class="fw-bold text-navy mb-0" style="font-size: 1.4rem;">
                            Track Booking #<?= e($booking['booking_number']) ?>
                        </h3>
                        <span id="liveStatusBadgeWrap"><?= getStatusBadge($booking['status']) ?></span>
                    </div>
                    <p class="text-muted small mb-0 mt-1">
                        <?= e($booking['service_title']) ?> &bull; Scheduled for <?= formatDate($booking['booking_date'], 'd M Y') ?> at <?= date('h:i A', strtotime($booking['booking_time'])) ?>
                    </p>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <a href="<?= url('customer/bookings.php') ?>" class="btn btn-outline-secondary btn-sm rounded-pill px-3 py-2">
                    <i class="bi bi-arrow-left me-1"></i> Back to Bookings
                </a>
                <a href="#" id="btnOpenInGoogleMaps" target="_blank" rel="noopener" class="btn btn-hs-primary btn-sm rounded-pill px-3 py-2">
                    <i class="bi bi-map-fill me-1"></i> Open in Google Maps
                </a>
            </div>
        </div>

        <div class="row g-4">
            <!-- Left Column: Live Map + ETA Banner -->
            <div class="col-lg-8">
                <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white mb-4">
                    <!-- Top Telemetry & ETA Strip -->
                    <div class="p-3 px-4 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2 bg-surface">
                        <div class="d-flex align-items-center gap-3">
                            <div class="tracking-eta-icon">
                                <i class="bi bi-clock-history"></i>
                            </div>
                            <div>
                                <div class="small text-muted fw-semibold">Estimated Arrival Time</div>
                                <div class="fs-5 fw-bold text-navy" id="etaHeadlineText">Calculating ETA...</div>
                            </div>
                        </div>

                        <div class="text-end">
                            <div class="d-flex align-items-center gap-2 justify-content-end">
                                <span class="badge bg-light text-dark border rounded-pill px-2 py-1" id="etaDistanceBadge">-- km</span>
                                <span class="badge bg-secondary-subtle text-secondary rounded-pill px-2 py-1" id="gpsModeBadge">
                                    <i class="bi bi-broadcast me-1"></i> Checking GPS...
                                </span>
                            </div>
                            <div class="text-muted mt-1" style="font-size: 0.72rem;" id="lastSyncedLabel">
                                Auto-refreshing every 6 seconds
                            </div>
                        </div>
                    </div>

                    <!-- Map Canvas -->
                    <div class="position-relative">
                        <div id="liveTrackingMap" class="tracking-hero-map"></div>

                        <!-- Floating Legend Pill -->
                        <div class="tracking-map-legend shadow-sm">
                            <span class="me-3"><i class="bi bi-scooter text-teal me-1"></i> Technician</span>
                            <span><i class="bi bi-house-heart-fill text-danger me-1"></i> Your Location</span>
                        </div>
                    </div>
                </div>

                <!-- 5-Step Booking Progress Timeline -->
                <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="fw-bold text-navy mb-0">
                            <i class="bi bi-list-check text-teal me-2"></i> Live Booking Progress
                        </h6>
                        <span class="small text-muted" id="mapEngineTag">
                            <?= $useGoogleMaps ? 'Powered by Google Maps' : 'Powered by OpenStreetMap & OSRM' ?>
                        </span>
                    </div>

                    <div class="tracking-timeline" id="bookingProgressTimeline">
                        <div class="tracking-step-item" data-step="pending">
                            <div class="tracking-step-circle"><i class="bi bi-check-lg"></i></div>
                            <div class="tracking-step-body">
                                <div class="fw-bold text-navy small">Booking Confirmed</div>
                                <div class="text-muted" style="font-size: 0.75rem;" id="stepTimePending"><?= formatDate($booking['created_at'], 'd M, h:i A') ?></div>
                            </div>
                        </div>
                        <div class="tracking-step-item" data-step="accepted">
                            <div class="tracking-step-circle"><i class="bi bi-hand-thumbs-up"></i></div>
                            <div class="tracking-step-body">
                                <div class="fw-bold text-navy small">Partner Accepted</div>
                                <div class="text-muted" style="font-size: 0.75rem;" id="stepTimeAccepted"><?= !empty($booking['accepted_at']) ? formatDate($booking['accepted_at'], 'd M, h:i A') : 'Pending' ?></div>
                            </div>
                        </div>
                        <div class="tracking-step-item" data-step="on_the_way">
                            <div class="tracking-step-circle"><i class="bi bi-scooter"></i></div>
                            <div class="tracking-step-body">
                                <div class="fw-bold text-navy small">Partner On the Way</div>
                                <div class="text-muted" style="font-size: 0.75rem;" id="stepTimeOnTheWay"><?= !empty($booking['on_the_way_at']) ? formatDate($booking['on_the_way_at'], 'd M, h:i A') : 'Waiting dispatch' ?></div>
                            </div>
                        </div>
                        <div class="tracking-step-item" data-step="in_progress">
                            <div class="tracking-step-circle"><i class="bi bi-tools"></i></div>
                            <div class="tracking-step-body">
                                <div class="fw-bold text-navy small">Work In Progress</div>
                                <div class="text-muted" style="font-size: 0.75rem;" id="stepTimeStarted"><?= !empty($booking['started_at']) ? formatDate($booking['started_at'], 'd M, h:i A') : 'Not started' ?></div>
                            </div>
                        </div>
                        <div class="tracking-step-item" data-step="completed">
                            <div class="tracking-step-circle"><i class="bi bi-patch-check-fill"></i></div>
                            <div class="tracking-step-body">
                                <div class="fw-bold text-navy small">Service Completed</div>
                                <div class="text-muted" style="font-size: 0.75rem;" id="stepTimeCompleted"><?= !empty($booking['completed_at']) ? formatDate($booking['completed_at'], 'd M, h:i A') : 'Pending' ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Technician & Service Summary -->
            <div class="col-lg-4">
                <!-- Assigned Technician Card -->
                <div class="card border-0 shadow-sm rounded-4 p-4 bg-white mb-4">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <span class="text-uppercase text-muted fw-bold" style="font-size: 0.72rem; letter-spacing: 0.05em;">Assigned Professional</span>
                        <span class="badge bg-teal-subtle text-teal rounded-pill px-2 py-1 small">
                            <i class="bi bi-patch-check-fill me-1"></i> Verified
                        </span>
                    </div>

                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="rounded-circle bg-teal text-white d-flex align-items-center justify-content-center fw-bold fs-4 flex-shrink-0" style="width: 54px; height: 54px;">
                            <?= strtoupper(substr($booking['business_name'] ?: $booking['provider_name'], 0, 1)) ?>
                        </div>
                        <div class="min-w-0">
                            <h5 class="fw-bold text-navy mb-0 text-truncate"><?= e($booking['business_name'] ?: $booking['provider_name']) ?></h5>
                            <div class="text-muted small"><?= e($booking['provider_name']) ?></div>
                            <div class="small mt-1">
                                <span class="badge bg-warning-subtle text-warning-emphasis rounded-pill">
                                    <i class="bi bi-star-fill text-warning me-1"></i> <?= number_format((float)($booking['rating_avg'] ?? 4.8), 1) ?>
                                </span>
                                <span class="text-muted ms-1">(<?= (int)($booking['rating_count'] ?? 0) ?> jobs)</span>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($booking['provider_phone'])): ?>
                        <a href="tel:<?= e($booking['provider_phone']) ?>" class="btn btn-hs-primary w-100 rounded-pill py-2 fw-bold">
                            <i class="bi bi-telephone-fill me-1"></i> Call Technician (<?= e($booking['provider_phone']) ?>)
                        </a>
                    <?php endif; ?>
                </div>

                <!-- Destination & Payment Card -->
                <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
                    <span class="text-uppercase text-muted fw-bold d-block mb-3" style="font-size: 0.72rem; letter-spacing: 0.05em;">Booking Summary</span>

                    <div class="d-flex align-items-start gap-2 mb-3">
                        <i class="bi bi-geo-alt-fill text-teal fs-5"></i>
                        <div>
                            <div class="fw-bold text-navy small">Service Address</div>
                            <div class="text-muted small"><?= e($fullAddress ?: 'Saved Address') ?></div>
                        </div>
                    </div>

                    <div class="d-flex align-items-start gap-2 mb-3">
                        <i class="bi bi-calendar2-check text-teal fs-5"></i>
                        <div>
                            <div class="fw-bold text-navy small">Scheduled Slot</div>
                            <div class="text-muted small"><?= formatDate($booking['booking_date'], 'd M Y') ?> &bull; <?= date('h:i A', strtotime($booking['booking_time'])) ?></div>
                        </div>
                    </div>

                    <hr class="my-3">

                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="small text-muted">Total Amount</div>
                            <div class="fs-4 fw-bold text-navy"><?= formatCurrency($booking['total_amount']) ?></div>
                        </div>
                        <div class="text-end">
                            <?= getPaymentBadge($booking['payment_status']) ?>
                            <div class="small text-muted mt-1"><?= ucfirst(e($booking['payment_method'])) ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<?php if ($useGoogleMaps): ?>
<script src="https://maps.googleapis.com/maps/api/js?key=<?= urlencode($googleMapsKey) ?>"></script>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const bookingId = <?= (int)$bookingId ?>;
    const trackingApiUrl = <?= json_encode(url('api/get-booking-tracking.php?booking_id=' . (int)$bookingId)) ?>;
    const useGoogleMaps = <?= $useGoogleMaps ? 'true' : 'false' ?>;

    const etaHeadline = document.getElementById('etaHeadlineText');
    const etaDistanceBadge = document.getElementById('etaDistanceBadge');
    const gpsModeBadge = document.getElementById('gpsModeBadge');
    const lastSyncedLabel = document.getElementById('lastSyncedLabel');
    const btnGoogleMaps = document.getElementById('btnOpenInGoogleMaps');

    let lMap = null, lProvMarker = null, lCustMarker = null, lRouteLine = null;
    let gMap = null, gProvMarker = null, gCustMarker = null, gDirectionsService = null, gDirectionsRenderer = null;
    let hasFitBounds = false;

    const statusOrder = ['pending', 'accepted', 'on_the_way', 'in_progress', 'completed'];

    function updateProgressTimeline(bookingData) {
        const st = bookingData.status;
        const currentIdx = statusOrder.indexOf(st);

        document.querySelectorAll('#bookingProgressTimeline .tracking-step-item').forEach(item => {
            const stepName = item.getAttribute('data-step');
            const stepIdx = statusOrder.indexOf(stepName);
            item.classList.remove('step-done', 'step-active');
            if (currentIdx >= 0) {
                if (stepIdx < currentIdx || st === 'completed') {
                    item.classList.add('step-done');
                } else if (stepIdx === currentIdx) {
                    item.classList.add('step-active');
                }
            }
        });

        // Sync live status badge in header
        const badgeWrap = document.getElementById('liveStatusBadgeWrap');
        if (badgeWrap) {
            const badgeMap = {
                pending: '<span class="badge badge-status badge-pending"><i class="bi bi-hourglass-split me-1"></i> Pending</span>',
                accepted: '<span class="badge badge-status badge-accepted"><i class="bi bi-hand-thumbs-up me-1"></i> Accepted</span>',
                on_the_way: '<span class="badge badge-status badge-on-the-way"><i class="bi bi-scooter me-1"></i> On the Way</span>',
                in_progress: '<span class="badge badge-status badge-in-progress"><i class="bi bi-gear-wide-connected me-1"></i> In Progress</span>',
                completed: '<span class="badge badge-status badge-completed"><i class="bi bi-check-circle-fill me-1"></i> Completed</span>',
                cancelled: '<span class="badge badge-status badge-cancelled"><i class="bi bi-x-circle-fill me-1"></i> Cancelled</span>',
                rejected: '<span class="badge badge-status badge-rejected"><i class="bi bi-slash-circle me-1"></i> Rejected</span>'
            };
            if (badgeMap[st]) badgeWrap.innerHTML = badgeMap[st];
        }
    }

    function initOrUpdateLeaflet(provLat, provLng, custLat, custLng, routeCoords) {
        if (typeof L === 'undefined') return;
        const defaultCenter = [custLat || provLat || 28.6315, custLng || provLng || 77.2167];

        if (!lMap) {
            lMap = L.map('liveTrackingMap', { center: defaultCenter, zoom: 13 });
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors'
            }).addTo(lMap);
        }

        const custIcon = L.divIcon({
            className: 'custom-track-pin',
            html: '<div class="cust-home-pin"><i class="bi bi-house-heart-fill"></i></div>',
            iconSize: [36, 36],
            iconAnchor: [18, 18]
        });

        const provIcon = L.divIcon({
            className: 'custom-track-pin',
            html: '<div class="tech-live-pin"><i class="bi bi-scooter"></i></div>',
            iconSize: [42, 42],
            iconAnchor: [21, 21]
        });

        if (custLat && custLng) {
            if (!lCustMarker) {
                lCustMarker = L.marker([custLat, custLng], { icon: custIcon }).addTo(lMap).bindPopup('Your Service Location');
            } else {
                lCustMarker.setLatLng([custLat, custLng]);
            }
        }

        if (provLat && provLng) {
            if (!lProvMarker) {
                lProvMarker = L.marker([provLat, provLng], { icon: provIcon }).addTo(lMap).bindPopup('Service Technician');
            } else {
                lProvMarker.setLatLng([provLat, provLng]);
            }
        }

        if (routeCoords && routeCoords.length >= 2) {
            if (lRouteLine) lMap.removeLayer(lRouteLine);
            lRouteLine = L.polyline(routeCoords, {
                color: '#C6A66B',
                weight: 5,
                opacity: 0.88
            }).addTo(lMap);
        } else if (provLat && provLng && custLat && custLng) {
            if (lRouteLine) lMap.removeLayer(lRouteLine);
            lRouteLine = L.polyline([[provLat, provLng], [custLat, custLng]], {
                color: '#20201E',
                weight: 4,
                dashArray: '8, 8',
                opacity: 0.8
            }).addTo(lMap);
        }

        if (!hasFitBounds && provLat && provLng && custLat && custLng) {
            const bounds = L.latLngBounds([[provLat, provLng], [custLat, custLng]]);
            lMap.fitBounds(bounds, { padding: [50, 50], maxZoom: 15 });
            hasFitBounds = true;
        }
    }

    function initOrUpdateGoogleMaps(provLat, provLng, custLat, custLng) {
        if (typeof google === 'undefined' || !google.maps) return;
        const center = { lat: custLat || provLat || 28.6315, lng: custLng || provLng || 77.2167 };

        if (!gMap) {
            gMap = new google.maps.Map(document.getElementById('liveTrackingMap'), {
                center: center,
                zoom: 14,
                mapTypeControl: false,
                streetViewControl: false
            });
            gDirectionsService = new google.maps.DirectionsService();
            gDirectionsRenderer = new google.maps.DirectionsRenderer({
                suppressMarkers: true,
                polylineOptions: { strokeColor: '#20201E', strokeWeight: 5 }
            });
            gDirectionsRenderer.setMap(gMap);
        }

        if (custLat && custLng) {
            if (!gCustMarker) {
                gCustMarker = new google.maps.Marker({
                    position: { lat: custLat, lng: custLng },
                    map: gMap,
                    title: 'Your Service Location'
                });
            } else {
                gCustMarker.setPosition({ lat: custLat, lng: custLng });
            }
        }

        if (provLat && provLng) {
            if (!gProvMarker) {
                gProvMarker = new google.maps.Marker({
                    position: { lat: provLat, lng: provLng },
                    map: gMap,
                    title: 'Technician Live Location',
                    icon: 'https://maps.google.com/mapfiles/ms/icons/green-dot.png'
                });
            } else {
                gProvMarker.setPosition({ lat: provLat, lng: provLng });
            }
        }

        if (provLat && provLng && custLat && custLng && gDirectionsService) {
            gDirectionsService.route({
                origin: { lat: provLat, lng: provLng },
                destination: { lat: custLat, lng: custLng },
                travelMode: google.maps.TravelMode.DRIVING
            }, function (result, status) {
                if (status === 'OK') {
                    gDirectionsRenderer.setDirections(result);
                }
            });
        }
    }

    function pollTrackingTelemetry() {
        fetch(trackingApiUrl)
            .then(r => r.json())
            .then(res => {
                if (!res.success) return;

                const bk = res.booking;
                const prov = res.provider;
                const cust = res.customer;
                const eta = res.eta;

                updateProgressTimeline(bk);

                // Update Google Maps external deep-link
                if (btnGoogleMaps && cust.lat && cust.lng) {
                    const dest = `${cust.lat},${cust.lng}`;
                    const orig = (prov.lat && prov.lng) ? `&origin=${prov.lat},${prov.lng}` : '';
                    btnGoogleMaps.href = `https://www.google.com/maps/dir/?api=1${orig}&destination=${dest}`;
                }

                // Update ETA Banner
                if (bk.status === 'pending') {
                    etaHeadline.textContent = 'Awaiting Partner Confirmation';
                    etaDistanceBadge.textContent = '--';
                } else if (bk.status === 'accepted' && !prov.is_live_gps) {
                    etaHeadline.textContent = eta ? `${eta.eta_text} (Partner scheduled)` : 'Partner Confirmed';
                    etaDistanceBadge.textContent = eta ? eta.distance_text : '--';
                } else if (bk.status === 'in_progress') {
                    etaHeadline.textContent = 'Technician has arrived & working';
                    etaDistanceBadge.textContent = 'On Site';
                } else if (bk.status === 'completed') {
                    etaHeadline.textContent = 'Service Completed';
                    etaDistanceBadge.textContent = 'Done';
                } else if (eta) {
                    etaHeadline.textContent = eta.eta_text;
                    etaDistanceBadge.textContent = eta.distance_text;
                } else {
                    etaHeadline.textContent = 'Locating Technician...';
                }

                // GPS status badge
                if (prov.is_live_gps) {
                    gpsModeBadge.className = 'badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1';
                    gpsModeBadge.innerHTML = '<span class="gps-live-dot me-1"></span> Live GPS';
                } else if (prov.lat && prov.lng) {
                    gpsModeBadge.className = 'badge bg-light text-secondary border rounded-pill px-2 py-1';
                    gpsModeBadge.innerHTML = '<i class="bi bi-geo-alt me-1"></i> Base Location';
                } else {
                    gpsModeBadge.className = 'badge bg-warning-subtle text-warning-emphasis rounded-pill px-2 py-1';
                    gpsModeBadge.innerHTML = '<i class="bi bi-hourglass-split me-1"></i> Waiting GPS';
                }

                if (lastSyncedLabel) {
                    const updatedNote = prov.updated_ago ? `Technician GPS: ${prov.updated_ago}` : 'Auto-refreshing every 6s';
                    lastSyncedLabel.textContent = updatedNote;
                }

                if (useGoogleMaps) {
                    initOrUpdateGoogleMaps(prov.lat, prov.lng, cust.lat, cust.lng);
                } else {
                    initOrUpdateLeaflet(prov.lat, prov.lng, cust.lat, cust.lng, eta ? eta.route_coords : null);
                }
            })
            .catch(() => {});
    }

    pollTrackingTelemetry();
    setInterval(pollTrackingTelemetry, 6000);
});
</script>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
