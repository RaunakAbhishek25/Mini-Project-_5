<?php
/**
 * Ultra-Modern Smart Location Selector Modal Partial
 * HomeServices Booking Marketplace
 * Design: Urban Company & SaaS Dashboard Inspired
 */

if (!defined('ROOT_PATH')) {
    require_once __DIR__ . '/../config/config.php';
}

$activeLocation = getUserLocation();
$userSavedAddresses = [];

if (function_exists('isLoggedIn') && isLoggedIn() && hasRole(ROLE_CUSTOMER)) {
    try {
        $db = getDB();
        $stmtAddr = $db->prepare("SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC LIMIT 4");
        $stmtAddr->execute([currentUserId()]);
        $userSavedAddresses = $stmtAddr->fetchAll();
    } catch (Throwable $e) {
        $userSavedAddresses = [];
    }
}
?>
<!-- Smart Location Modal -->
<div class="modal fade smart-location-modal" id="smartLocationModal" tabindex="-1" aria-labelledby="smartLocationModalLabel" aria-hidden="true"
     data-current-lat="<?= e($activeLocation['lat'] ?? '28.6315') ?>"
     data-current-lng="<?= e($activeLocation['lng'] ?? '77.2167') ?>"
     data-current-formatted="<?= e($activeLocation['formatted'] ?? 'Delhi, NCR') ?>">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-2xl overflow-hidden hs-location-modal-card">
            
            <!-- Modal Header -->
            <div class="modal-header border-bottom-0 pb-2 pt-3 px-4 hs-cream-surface d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <div class="location-modal-icon-badge">
                        <i class="bi bi-geo-alt-fill" aria-hidden="true"></i>
                        <span class="location-icon-pulse"></span>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <h2 class="modal-title fw-bold hs-main-ink mb-0 hs-card-heading" id="smartLocationModalLabel">Select Service Location</h2>
                            <span class="hs-modal-eyebrow-tag">Doorstep Delivery</span>
                        </div>
                        <p class="hs-muted-ink hs-text-sm mb-0 mt-1">Choose your area, PIN code, or drag the interactive map marker</p>
                    </div>
                </div>
                <button type="button" class="hs-modal-icon-btn" data-bs-dismiss="modal" aria-label="Close">
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </div>

            <!-- Modal Body -->
            <div class="modal-body px-4 pt-2 pb-4 bg-surface">
                
                <!-- 1. Search Bar with Live Autocomplete -->
                <div class="location-search-field-wrapper mb-3 position-relative">
                    <i class="bi bi-search location-search-field-icon" aria-hidden="true"></i>
                    <input 
                        type="text" 
                        class="form-control location-modal-search-input" 
                        id="smartLocationSearchInput" 
                        placeholder="Search area, locality, city or 6-digit PIN code..." 
                        autocomplete="off"
                        aria-label="Search location">
                    <button type="button" class="hs-modal-icon-btn btn-clear-location-search d-none" id="btnClearLocationSearch" aria-label="Clear search">
                        <i class="bi bi-x" aria-hidden="true"></i>
                    </button>
                    <div class="spinner-border spinner-border-sm hs-gold-ink location-search-spinner d-none" id="locationSearchSpinner" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                </div>

                <!-- 2. Autocomplete Results Dropdown (Dynamically Populated) -->
                <div class="location-results-container d-none mb-3" id="locationSearchResultsContainer">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-uppercase hs-muted-ink fw-bold hs-text-xs hs-tracking">
                            Search Suggestions
                        </span>
                        <span class="hs-text-xs hs-gold-ink fw-semibold">Click to Pin on Map</span>
                    </div>
                    <div class="list-group list-group-flush location-suggestions-list shadow-sm overflow-hidden border hs-radius-md-box" id="locationSuggestionsList">
                        <!-- Populated by JavaScript -->
                    </div>
                </div>

                <!-- 3. GPS Current Location Button -->
                <div class="mb-3">
                    <button type="button" class="btn-detect-gps-box w-100 text-start" id="btnDetectCurrentLocation">
                        <div class="d-flex align-items-center gap-3">
                            <div class="gps-target-circle" id="gpsTargetCircle">
                                <i class="bi bi-crosshair hs-text-md" id="gpsTargetIcon"></i>
                                <span class="gps-radar-wave"></span>
                            </div>
                            <div class="flex-grow-1">
                                <div class="fw-bold hs-main-ink hs-text-base d-flex align-items-center gap-2">
                                    <span id="gpsButtonMainText">Detect My Current Location</span>
                                    <span class="hs-modal-eyebrow-tag">Live GPS</span>
                                </div>
                                <div class="hs-muted-ink hs-text-sm" id="gpsButtonSubText">Automatically pinpoint your exact doorstep coordinates</div>
                            </div>
                            <div class="d-flex align-items-center gap-1 hs-gold-ink fw-semibold hs-text-sm">
                                <span>Locate</span>
                                <i class="bi bi-chevron-right hs-text-xs" id="gpsChevronIcon"></i>
                            </div>
                        </div>
                    </button>
                </div>

                <!-- 4. Interactive Leaflet Map with Draggable Marker -->
                <div class="location-map-section mb-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-uppercase hs-muted-ink fw-bold hs-text-xs hs-tracking">
                            <i class="bi bi-map-fill hs-gold-ink me-1" aria-hidden="true"></i> Interactive Map Pin
                        </span>
                        <span class="hs-text-xs hs-muted-ink">
                            <i class="bi bi-arrows-move me-1" aria-hidden="true"></i> Drag pin to exact doorstep
                        </span>
                    </div>

                    <div class="location-map-wrapper position-relative overflow-hidden border shadow-sm">
                        <!-- Map Canvas Container -->
                        <div id="locationPickerMap" class="location-picker-map-canvas" style="height: 250px; width: 100%;"></div>

                        <!-- Floating Live Geocoded Address Pill on Map -->
                        <div class="map-floating-address-badge d-flex align-items-center gap-2" id="mapFloatingBadge">
                            <span class="badge-pin-dot"></span>
                            <span class="hs-text-xs fw-bold hs-main-ink text-truncate" id="mapFloatingAddressText" style="max-width: 320px;">
                                <?= e($activeLocation['formatted'] ?? 'Pinpoint your exact doorstep') ?>
                            </span>
                            <span class="hs-modal-eyebrow-tag" id="mapPinBadgeStatus">Pinned</span>
                        </div>

                        <!-- Floating Recenter Button on Map -->
                        <button type="button" class="hs-modal-icon-btn btn-map-recenter shadow-sm" id="btnMapRecenter" title="Center to My GPS Location">
                            <i class="bi bi-crosshair2 hs-gold-ink hs-text-base" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <!-- 5. Saved Addresses (Home, Office, Other) -->
                <?php if (!empty($userSavedAddresses)): ?>
                    <div class="saved-addresses-section mb-3">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-uppercase hs-muted-ink fw-bold hs-text-xs hs-tracking">
                                <i class="bi bi-bookmark-heart hs-gold-ink me-1"></i> Saved Addresses
                            </span>
                            <a href="<?= url('customer/addresses.php') ?>" class="hs-text-xs hs-gold-ink text-decoration-none fw-semibold">
                                Manage <i class="bi bi-arrow-right"></i>
                            </a>
                        </div>

                        <div class="row g-2">
                            <?php foreach ($userSavedAddresses as $savedAddr): 
                                $titleLower = strtolower($savedAddr['title'] ?? 'home');
                                $iconClass = 'bi-house-door-fill';
                                $typeTheme = 'addr-card-home';
                                if (strpos($titleLower, 'office') !== false || strpos($titleLower, 'work') !== false) {
                                    $iconClass = 'bi-building-fill';
                                    $typeTheme = 'addr-card-office';
                                } elseif (strpos($titleLower, 'other') !== false || strpos($titleLower, 'villa') !== false) {
                                    $iconClass = 'bi-geo-alt-fill';
                                    $typeTheme = 'addr-card-other';
                                }
                            ?>
                                <div class="col-sm-6">
                                    <div class="saved-address-chip-card <?= $typeTheme ?>" 
                                         role="button" 
                                         data-city="<?= e($savedAddr['city']) ?>" 
                                         data-area="<?= e($savedAddr['address_line1']) ?>" 
                                         data-state="<?= e($savedAddr['state']) ?>" 
                                         data-pin="<?= e($savedAddr['postal_code']) ?>"
                                         data-formatted="<?= e($savedAddr['address_line1'] . ', ' . $savedAddr['city']) ?>">
                                        <div class="d-flex align-items-start gap-2">
                                            <div class="saved-addr-icon-pill">
                                                <i class="bi <?= $iconClass ?>"></i>
                                            </div>
                                            <div class="flex-grow-1 min-w-0">
                                                <div class="d-flex align-items-center justify-content-between">
                                                    <span class="fw-bold hs-main-ink hs-text-sm"><?= e($savedAddr['title']) ?></span>
                                                    <?php if ($savedAddr['is_default']): ?>
                                                        <span class="hs-modal-eyebrow-tag">Default</span>
                                                    <?php endif; ?>
                                                </div>
                                                <p class="hs-muted-ink hs-text-xs mb-0 text-truncate">
                                                    <?= e($savedAddr['address_line1']) ?>
                                                </p>
                                                <span class="hs-muted-ink hs-text-xs fw-medium">
                                                    <?= e($savedAddr['city']) ?> - <?= e($savedAddr['postal_code']) ?>
                                                </span>
                                            </div>
                                            <i class="bi bi-chevron-right hs-muted-ink hs-text-xs ms-1"></i>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- 6. Popular Cities Quick Chips -->
                <div class="popular-cities-section" id="popularCitiesSection">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-uppercase hs-muted-ink fw-bold hs-text-xs hs-tracking">
                            <i class="bi bi-buildings hs-gold-ink me-1" aria-hidden="true"></i> Popular Metros &amp; Cities
                        </span>
                        <span class="hs-text-xs hs-muted-ink">Instant Switch</span>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn-city-chip <?= (($activeLocation['city'] ?? '') === 'Delhi') ? 'active-city' : '' ?>" 
                                data-city="Delhi" data-area="Connaught Place" data-state="Delhi NCR" data-pin="110001" data-lat="28.6315" data-lng="77.2167">
                            <i class="bi bi-building me-1"></i> Delhi NCR
                        </button>
                        <button type="button" class="btn-city-chip <?= (($activeLocation['city'] ?? '') === 'Mumbai') ? 'active-city' : '' ?>" 
                                data-city="Mumbai" data-area="Bandra West" data-state="Maharashtra" data-pin="400050" data-lat="19.0596" data-lng="72.8295">
                            Mumbai
                        </button>
                        <button type="button" class="btn-city-chip <?= (($activeLocation['city'] ?? '') === 'Bengaluru') ? 'active-city' : '' ?>" 
                                data-city="Bengaluru" data-area="Koramangala" data-state="Karnataka" data-pin="560034" data-lat="12.9352" data-lng="77.6245">
                            Bengaluru
                        </button>
                        <button type="button" class="btn-city-chip <?= (($activeLocation['city'] ?? '') === 'Pune') ? 'active-city' : '' ?>" 
                                data-city="Pune" data-area="Hinjewadi" data-state="Maharashtra" data-pin="411057" data-lat="18.5913" data-lng="73.7389">
                            Pune
                        </button>
                        <button type="button" class="btn-city-chip <?= (($activeLocation['city'] ?? '') === 'Hyderabad') ? 'active-city' : '' ?>" 
                                data-city="Hyderabad" data-area="Gachibowli" data-state="Telangana" data-pin="500032" data-lat="17.4401" data-lng="78.3489">
                            Hyderabad
                        </button>
                        <button type="button" class="btn-city-chip <?= (($activeLocation['city'] ?? '') === 'Noida') ? 'active-city' : '' ?>" 
                                data-city="Noida" data-area="Sector 18" data-state="Uttar Pradesh" data-pin="201301" data-lat="28.5708" data-lng="77.3261">
                            Noida
                        </button>
                        <button type="button" class="btn-city-chip <?= (($activeLocation['city'] ?? '') === 'Gurgaon') ? 'active-city' : '' ?>" 
                                data-city="Gurgaon" data-area="DLF Cyber City" data-state="Haryana" data-pin="122002" data-lat="28.4950" data-lng="77.0895">
                            Gurgaon
                        </button>
                        <button type="button" class="btn-city-chip <?= (($activeLocation['city'] ?? '') === 'Chennai') ? 'active-city' : '' ?>" 
                                data-city="Chennai" data-area="T. Nagar" data-state="Tamil Nadu" data-pin="600017" data-lat="13.0418" data-lng="80.2341">
                            Chennai
                        </button>
                        <button type="button" class="btn-city-chip <?= (($activeLocation['city'] ?? '') === 'Kolkata') ? 'active-city' : '' ?>" 
                                data-city="Kolkata" data-area="Salt Lake" data-state="West Bengal" data-pin="700091" data-lat="22.5867" data-lng="88.4178">
                            Kolkata
                        </button>
                        <button type="button" class="btn-city-chip <?= (($activeLocation['city'] ?? '') === 'Patna') ? 'active-city' : '' ?>" 
                                data-city="Patna" data-area="Fraser Road" data-state="Bihar" data-pin="800001" data-lat="25.6080" data-lng="85.1376">
                            Patna
                        </button>
                        <button type="button" class="btn-city-chip <?= (($activeLocation['city'] ?? '') === 'Ahmedabad') ? 'active-city' : '' ?>" 
                                data-city="Ahmedabad" data-area="Satellite" data-state="Gujarat" data-pin="380015" data-lat="23.0300" data-lng="72.5178">
                            Ahmedabad
                        </button>
                        <button type="button" class="btn-city-chip <?= (($activeLocation['city'] ?? '') === 'Jaipur') ? 'active-city' : '' ?>" 
                                data-city="Jaipur" data-area="Malviya Nagar" data-state="Rajasthan" data-pin="302017" data-lat="26.8530" data-lng="75.8050">
                            Jaipur
                        </button>
                        <button type="button" class="btn-city-chip <?= (($activeLocation['city'] ?? '') === 'Chandigarh') ? 'active-city' : '' ?>" 
                                data-city="Chandigarh" data-area="Sector 17" data-state="Chandigarh" data-pin="160017" data-lat="30.7400" data-lng="76.7800">
                            Chandigarh
                        </button>
                    </div>
                </div>

                <!-- 7. Location Error / Warning Alert (hidden by default) -->
                <div class="alert alert-danger p-3 hs-text-sm mt-3 hs-radius-md-box d-none align-items-center gap-2 border-0 shadow-sm" id="locationModalAlert">
                    <i class="bi bi-exclamation-triangle-fill hs-text-md"></i>
                    <span id="locationModalAlertText"></span>
                </div>
            </div>

            <!-- Modal Footer with Active Location Summary & Confirm Button -->
            <div class="modal-footer border-top hs-cream-surface px-4 py-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <div class="active-check-circle">
                        <i class="bi bi-check2"></i>
                    </div>
                    <div>
                        <div class="hs-text-xs hs-muted-ink">Currently Selected Location</div>
                        <strong class="hs-main-ink hs-text-sm active-loc-text" id="modalActiveLocText">
                            <?= e($activeLocation['formatted'] ?? 'Delhi, NCR') ?>
                        </strong>
                    </div>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn-nav-login" data-bs-dismiss="modal">
                        Cancel
                    </button>
                    <button type="button" class="btn-hero-search-submit" id="btnConfirmModalLocation" data-bs-dismiss="modal">
                        <i class="bi bi-check-circle-fill me-1"></i> Confirm Location
                    </button>
                </div>
            </div>

        </div>
    </div>
</div>
