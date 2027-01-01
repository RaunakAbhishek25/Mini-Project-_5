/**
 * HomeServices - Premium Interactive Location Engine
 * Features:
 * - Interactive Leaflet Map with OpenStreetMap Standard Tiles (No API key required)
 * - Draggable Doorstep Marker & Live Reverse Geocoding
 * - Live Autocomplete Suggestions with 250ms Debouncing & Accurate GPS Coordinates
 * - Instant map centering via map.setView() on search selection
 * - Single-shot GPS Browser Geolocation via navigator.geolocation.getCurrentPosition()
 * - Home, Office, Other Saved Addresses Quick Selection
 * - Real-time Session, LocalStorage & Booking Form Sync
 */

(function () {
    'use strict';

    // Base API path detection
    function getApiUrl(endpoint) {
        const scriptTags = document.querySelectorAll('script[src*="location.js"]');
        let baseUrl = '';
        if (scriptTags.length > 0) {
            const src = scriptTags[0].src;
            baseUrl = src.substring(0, src.indexOf('/assets/'));
        }
        return (baseUrl ? baseUrl : '') + '/api/' + endpoint;
    }

    // Debounce helper
    function debounce(func, wait) {
        let timeout;
        return function (...args) {
            clearTimeout(timeout);
            timeout = setTimeout(() => func.apply(this, args), wait);
        };
    }

    // Escape HTML helper
    function escapeHtml(string) {
        const div = document.createElement('div');
        div.textContent = string || '';
        return div.innerHTML;
    }

    function escapeRegExp(string) {
        return string.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    document.addEventListener('DOMContentLoaded', function () {
        // UI Elements
        const searchInput = document.getElementById('smartLocationSearchInput');
        const clearBtn = document.getElementById('btnClearLocationSearch');
        const spinner = document.getElementById('locationSearchSpinner');
        const resultsContainer = document.getElementById('locationSearchResultsContainer');
        const suggestionsList = document.getElementById('locationSuggestionsList');
        const popularCitiesSec = document.getElementById('popularCitiesSection');
        const gpsBtn = document.getElementById('btnDetectCurrentLocation');
        const gpsTargetCircle = document.getElementById('gpsTargetCircle');
        const gpsMainText = document.getElementById('gpsButtonMainText');
        const gpsSubText = document.getElementById('gpsButtonSubText');
        const alertBox = document.getElementById('locationModalAlert');
        const alertText = document.getElementById('locationModalAlertText');

        const navbarDisplay = document.getElementById('selectedLocationDisplay');
        const heroLocDisplay = document.getElementById('heroLocationDisplayText');
        const heroLocInput = document.getElementById('heroSearchLocationInput');
        const modalActiveText = document.getElementById('modalActiveLocText');
        const mapFloatingText = document.getElementById('mapFloatingAddressText');
        const mapPinBadgeStatus = document.getElementById('mapPinBadgeStatus');
        const btnMapRecenter = document.getElementById('btnMapRecenter');
        const btnConfirmModal = document.getElementById('btnConfirmModalLocation');
        const modalEl = document.getElementById('smartLocationModal');

        // Global Leaflet map and marker instances
        let leafletMap = null;
        let leafletMarker = null;
        let activeCoordinates = { lat: 28.6315, lng: 77.2167 }; // Default Central Delhi
        let isMapInitialized = false;
        let pendingReverseGeocode = null;

        // Read initial coordinates from modal data-attributes or localStorage
        if (modalEl) {
            const mLat = parseFloat(modalEl.getAttribute('data-current-lat'));
            const mLng = parseFloat(modalEl.getAttribute('data-current-lng'));
            if (!isNaN(mLat) && !isNaN(mLng) && mLat !== 0 && mLng !== 0) {
                activeCoordinates.lat = mLat;
                activeCoordinates.lng = mLng;
            }
        }
        try {
            const storedLoc = localStorage.getItem('hs_user_location');
            if (storedLoc) {
                const parsed = JSON.parse(storedLoc);
                const pLat = parseFloat(parsed.lat || parsed.latitude);
                const pLng = parseFloat(parsed.lng || parsed.longitude);
                if (!isNaN(pLat) && !isNaN(pLng) && pLat !== 0 && pLng !== 0) {
                    activeCoordinates.lat = pLat;
                    activeCoordinates.lng = pLng;
                }
            }
        } catch (e) {}

        // Custom Leaflet Pin Icon in Brand Teal (#009879)
        function createCustomPinIcon() {
            if (typeof L === 'undefined') return null;
            return L.divIcon({
                className: 'custom-leaflet-marker-wrap',
                html: `
                    <div class="hs-map-doorstep-pin">
                        <div class="hs-pin-bubble shadow-sm">
                            <i class="bi bi-house-door-fill"></i>
                        </div>
                        <div class="hs-pin-tip"></div>
                        <div class="hs-pin-radar-ring"></div>
                    </div>
                `,
                iconSize: [40, 52],
                iconAnchor: [20, 50],
                popupAnchor: [0, -45]
            });
        }

        // Initialize Leaflet Map inside Modal
        function initLocationPickerMap() {
            const mapContainer = document.getElementById('locationPickerMap');
            if (!mapContainer || typeof L === 'undefined') return;

            if (isMapInitialized && leafletMap) {
                leafletMap.invalidateSize();
                if (activeCoordinates.lat && activeCoordinates.lng) {
                    leafletMap.setView([activeCoordinates.lat, activeCoordinates.lng], leafletMap.getZoom() || 15);
                    if (leafletMarker) {
                        leafletMarker.setLatLng([activeCoordinates.lat, activeCoordinates.lng]);
                    }
                }
                return;
            }

            // Create Leaflet map
            leafletMap = L.map('locationPickerMap', {
                center: [activeCoordinates.lat, activeCoordinates.lng],
                zoom: 15,
                zoomControl: false,
                attributionControl: true
            });

            // OpenStreetMap Standard Map Tiles (Free, reliable, no API key required)
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors'
            }).addTo(leafletMap);

            // Add smooth zoom control in top-right
            L.control.zoom({ position: 'topright' }).addTo(leafletMap);

            // Add Draggable Marker
            const pinIcon = createCustomPinIcon();
            leafletMarker = L.marker([activeCoordinates.lat, activeCoordinates.lng], {
                draggable: true,
                icon: pinIcon,
                title: 'Drag me to your doorstep!'
            }).addTo(leafletMap);

            // Marker Drag Events
            leafletMarker.on('dragstart', function () {
                if (mapPinBadgeStatus) {
                    mapPinBadgeStatus.textContent = 'Dragging...';
                    mapPinBadgeStatus.className = 'badge bg-warning-subtle text-warning-emphasis rounded-pill small';
                }
            });

            leafletMarker.on('dragend', function (e) {
                const newPos = e.target.getLatLng();
                activeCoordinates.lat = newPos.lat;
                activeCoordinates.lng = newPos.lng;
                reverseGeocodeMapCoordinates(newPos.lat, newPos.lng);
            });

            // Map click to position marker
            leafletMap.on('click', function (e) {
                if (leafletMarker) {
                    leafletMarker.setLatLng(e.latlng);
                    activeCoordinates.lat = e.latlng.lat;
                    activeCoordinates.lng = e.latlng.lng;
                    reverseGeocodeMapCoordinates(e.latlng.lat, e.latlng.lng);
                }
            });

            isMapInitialized = true;
            setTimeout(() => {
                if (leafletMap) leafletMap.invalidateSize();
            }, 300);
        }

        // Reverse Geocode when Map Marker is dropped or clicked
        function reverseGeocodeMapCoordinates(lat, lng) {
            if (mapFloatingText) {
                mapFloatingText.textContent = 'Identifying exact doorstep...';
            }
            if (mapPinBadgeStatus) {
                mapPinBadgeStatus.textContent = 'Locating...';
                mapPinBadgeStatus.className = 'badge bg-info-subtle text-info-emphasis rounded-pill small';
            }

            if (pendingReverseGeocode) {
                clearTimeout(pendingReverseGeocode);
            }

            pendingReverseGeocode = setTimeout(() => {
                fetch(getApiUrl(`reverse-geocode.php?lat=${encodeURIComponent(lat)}&lng=${encodeURIComponent(lng)}`))
                    .then(response => response.json())
                    .then(res => {
                        if (res.success && res.location) {
                            const loc = res.location;
                            const formatted = loc.formatted || (loc.area ? `${loc.area}, ${loc.city}` : loc.city);

                            if (mapFloatingText) mapFloatingText.textContent = formatted;
                            if (mapPinBadgeStatus) {
                                mapPinBadgeStatus.textContent = 'Pinned';
                                mapPinBadgeStatus.className = 'badge bg-teal text-white rounded-pill small';
                            }
                            if (modalActiveText) modalActiveText.textContent = formatted;
                            if (navbarDisplay) navbarDisplay.textContent = formatted;
                            if (heroLocDisplay) heroLocDisplay.textContent = formatted;
                            if (heroLocInput) heroLocInput.value = loc.city || formatted;
                            if (searchInput) searchInput.value = formatted;

                            // Sync booking form fields if present on page
                            const bookingLine1 = document.getElementById('newAddrLine1');
                            const bookingCity = document.getElementById('newCityInput');
                            const bookingPin = document.getElementById('newPinInput');
                            if (bookingLine1 && (loc.area || formatted)) bookingLine1.value = loc.area || formatted;
                            if (bookingCity && loc.city) bookingCity.value = loc.city;
                            if (bookingPin && loc.pincode) bookingPin.value = loc.pincode;

                            // Update active coordinates
                            loc.lat = lat;
                            loc.lng = lng;
                            loc.latitude = lat;
                            loc.longitude = lng;

                            // Update session and local storage
                            saveLocationSession(loc, false);
                            try {
                                localStorage.setItem('hs_user_location', JSON.stringify(loc));
                            } catch (e) {}

                            showLocationToast('📍 Doorstep pinned: ' + formatted);
                        } else {
                            const coordText = `Lat: ${lat.toFixed(4)}, Lng: ${lng.toFixed(4)}`;
                            if (mapFloatingText) mapFloatingText.textContent = coordText;
                            if (mapPinBadgeStatus) {
                                mapPinBadgeStatus.textContent = 'Pinned';
                                mapPinBadgeStatus.className = 'badge bg-teal text-white rounded-pill small';
                            }
                        }
                    })
                    .catch(err => {
                        console.warn('Map reverse geocoding failed:', err);
                        const coordText = `Lat: ${lat.toFixed(4)}, Lng: ${lng.toFixed(4)}`;
                        if (mapFloatingText) mapFloatingText.textContent = coordText;
                    });
            }, 300);
        }

        // Save location data to session via API
        function saveLocationSession(locData, reloadIfServices = false) {
            const csrfMeta = document.querySelector('meta[name="csrf-token"]');
            const headers = { 'Content-Type': 'application/json' };
            if (csrfMeta && csrfMeta.content) {
                headers['X-CSRF-TOKEN'] = csrfMeta.content;
            }
            fetch(getApiUrl('set-location.php'), {
                method: 'POST',
                headers: headers,
                body: JSON.stringify(locData)
            }).then(r => r.json()).then(res => {
                if (reloadIfServices && window.location.pathname.includes('services.php')) {
                    const currentUrl = new URL(window.location.href);
                    currentUrl.searchParams.set('location', locData.city || 'Delhi');
                    if (locData.pincode) currentUrl.searchParams.set('pin', locData.pincode);
                    window.location.href = currentUrl.toString();
                }
            }).catch(err => {
                console.warn('Location session save error:', err);
            });
        }

        // Geocode plain text address to map coordinates on the fly via OpenStreetMap Nominatim
        function geocodeAddressToMap(queryText) {
            if (!queryText || queryText.length < 2) return;
            const cleanQ = queryText.replace(/India/i, '').trim() + ', India';
            fetch(`https://nominatim.openstreetmap.org/search?q=${encodeURIComponent(cleanQ)}&format=json&limit=1&countrycodes=in`)
                .then(r => r.json())
                .then(data => {
                    if (data && data.length > 0 && data[0].lat && data[0].lon) {
                        const lat = parseFloat(data[0].lat);
                        const lng = parseFloat(data[0].lon);
                        activeCoordinates.lat = lat;
                        activeCoordinates.lng = lng;

                        if (leafletMap) {
                            leafletMap.setView([lat, lng], 16);
                            leafletMap.invalidateSize();
                        }
                        if (leafletMarker) {
                            leafletMarker.setLatLng([lat, lng]);
                        }

                        // Update session with detected coordinates
                        saveLocationSession({
                            city: queryText,
                            lat: lat,
                            lng: lng,
                            latitude: lat,
                            longitude: lng,
                            formatted: queryText
                        }, false);
                    }
                })
                .catch(e => console.warn('Nominatim geocode failed:', e));
        }

        // Full application of location to DOM, Session, Leaflet Map and Booking Form
        function applyLocation(locData, reloadIfServices = false, moveMap = true) {
            const rawLat = (locData.lat !== undefined && locData.lat !== null) ? locData.lat : locData.latitude;
            const rawLng = (locData.lng !== undefined && locData.lng !== null) ? locData.lng : locData.longitude;
            const targetLat = (rawLat !== undefined && rawLat !== null && rawLat !== '') ? parseFloat(rawLat) : null;
            const targetLng = (rawLng !== undefined && rawLng !== null && rawLng !== '') ? parseFloat(rawLng) : null;

            const area = (locData.area || '').trim();
            const city = (locData.city || '').trim();
            const pin = (locData.pincode || '').trim();
            const state = (locData.state || '').trim();

            let formatted = locData.formatted || '';
            if (!formatted) {
                if (area && city && area.toLowerCase() !== city.toLowerCase()) {
                    formatted = `${area}, ${city}`;
                } else {
                    formatted = city || area || 'Selected Location';
                }
            }

            // Standardize object properties
            locData.lat = targetLat;
            locData.lng = targetLng;
            locData.latitude = targetLat;
            locData.longitude = targetLng;
            locData.city = city;
            locData.area = area;
            locData.pincode = pin;
            locData.state = state;
            locData.formatted = formatted;

            // Update DOM displays across the entire site
            if (navbarDisplay) navbarDisplay.textContent = formatted;
            if (heroLocDisplay) heroLocDisplay.textContent = formatted;
            if (heroLocInput) heroLocInput.value = city || formatted;
            if (modalActiveText) modalActiveText.textContent = formatted;
            if (mapFloatingText) mapFloatingText.textContent = formatted;
            if (mapPinBadgeStatus) {
                mapPinBadgeStatus.textContent = 'Pinned';
                mapPinBadgeStatus.className = 'badge bg-teal text-white rounded-pill small';
            }

            // Synchronize on-page booking delivery address form
            const bookingLine1 = document.getElementById('newAddrLine1');
            const bookingCity = document.getElementById('newCityInput');
            const bookingPin = document.getElementById('newPinInput');
            if (bookingLine1 && (area || formatted)) bookingLine1.value = area || formatted;
            if (bookingCity && city) bookingCity.value = city;
            if (bookingPin && pin) bookingPin.value = pin;

            // Update modal dataset attributes
            if (modalEl) {
                if (targetLat) modalEl.setAttribute('data-current-lat', targetLat);
                if (targetLng) modalEl.setAttribute('data-current-lng', targetLng);
                modalEl.setAttribute('data-current-formatted', formatted);
            }

            // Cache in LocalStorage
            try {
                localStorage.setItem('hs_user_location', JSON.stringify(locData));
            } catch (e) {}

            // Center Leaflet Map on selected location using map.setView()
            if (moveMap && targetLat !== null && targetLng !== null && !isNaN(targetLat) && !isNaN(targetLng) && targetLat !== 0 && targetLng !== 0) {
                activeCoordinates.lat = targetLat;
                activeCoordinates.lng = targetLng;

                if (leafletMap) {
                    leafletMap.setView([targetLat, targetLng], 16);
                    leafletMap.invalidateSize();
                }
                if (leafletMarker) {
                    leafletMarker.setLatLng([targetLat, targetLng]);
                }
            } else if (moveMap && (targetLat === null || isNaN(targetLat) || targetLat === 0)) {
                // Dynamic geocoding fallback for unseeded locations
                geocodeAddressToMap(formatted || city);
            }

            // Save to server session
            saveLocationSession(locData, reloadIfServices);

            // Show subtle notification toast
            showLocationToast('📍 Location set to ' + formatted);
        }

        // Alert message helpers
        function showAlert(msg) {
            if (alertBox && alertText) {
                alertText.textContent = msg;
                alertBox.classList.remove('d-none');
                alertBox.classList.add('d-flex');
            }
        }

        function hideAlert() {
            if (alertBox) {
                alertBox.classList.add('d-none');
                alertBox.classList.remove('d-flex');
            }
        }

        // Modal Lifecycle Event: Trigger map resize and initialization
        if (modalEl) {
            modalEl.addEventListener('shown.bs.modal', function () {
                initLocationPickerMap();
                if (leafletMap) {
                    leafletMap.invalidateSize();
                    if (activeCoordinates.lat && activeCoordinates.lng) {
                        leafletMap.setView([activeCoordinates.lat, activeCoordinates.lng], 16);
                    }
                }
                if (searchInput) {
                    searchInput.focus();
                }
            });
        }

        // Map Re-center button click
        if (btnMapRecenter) {
            btnMapRecenter.addEventListener('click', function () {
                if (gpsBtn) {
                    gpsBtn.click();
                }
            });
        }

        // Confirm Location Button Click
        if (btnConfirmModal) {
            btnConfirmModal.addEventListener('click', function () {
                const storedLoc = localStorage.getItem('hs_user_location');
                let locObj = null;
                try {
                    if (storedLoc) locObj = JSON.parse(storedLoc);
                } catch (e) {}

                const currentText = (modalActiveText ? modalActiveText.textContent : '').trim();
                showLocationToast('✅ Service location confirmed: ' + (currentText || 'Saved'));

                if (locObj) {
                    saveLocationSession(locObj, true);
                } else if (window.location.pathname.includes('services.php')) {
                    window.location.reload();
                }
            });
        }

        // 1. Live Autocomplete Search Input Handler
        if (searchInput) {
            const handleSearch = debounce(function () {
                const query = searchInput.value.trim();
                hideAlert();

                if (clearBtn) {
                    if (query.length > 0) clearBtn.classList.remove('d-none');
                    else clearBtn.classList.add('d-none');
                }

                if (query.length < 2) {
                    if (resultsContainer) resultsContainer.classList.add('d-none');
                    if (popularCitiesSec) popularCitiesSec.classList.remove('d-none');
                    if (spinner) spinner.classList.add('d-none');
                    return;
                }

                if (spinner) spinner.classList.remove('d-none');

                fetch(getApiUrl('locations.php?q=' + encodeURIComponent(query)))
                    .then(response => response.json())
                    .then(result => {
                        if (spinner) spinner.classList.add('d-none');

                        if (result.success && result.data && result.data.length > 0) {
                            renderSuggestions(result.data, query);
                            if (resultsContainer) resultsContainer.classList.remove('d-none');
                            if (popularCitiesSec) popularCitiesSec.classList.add('d-none');
                        } else {
                            renderNoResults(query);
                            if (resultsContainer) resultsContainer.classList.remove('d-none');
                            if (popularCitiesSec) popularCitiesSec.classList.remove('d-none');
                        }
                    })
                    .catch(error => {
                        if (spinner) spinner.classList.add('d-none');
                        showAlert('Error searching locations. Please try again.');
                    });
            }, 250);

            searchInput.addEventListener('input', handleSearch);

            if (clearBtn) {
                clearBtn.addEventListener('click', function () {
                    searchInput.value = '';
                    clearBtn.classList.add('d-none');
                    if (resultsContainer) resultsContainer.classList.add('d-none');
                    if (popularCitiesSec) popularCitiesSec.classList.remove('d-none');
                    searchInput.focus();
                });
            }
        }

        // Render Search Suggestions HTML
        function renderSuggestions(items, query) {
            if (!suggestionsList) return;
            suggestionsList.innerHTML = '';

            items.forEach(item => {
                const a = document.createElement('a');
                a.href = '#';
                a.className = 'list-group-item list-group-item-action location-suggestion-item d-flex align-items-center justify-content-between p-3 border-0 border-bottom';

                const isPincodeMatch = /^\d+$/.test(query);
                const iconClass = isPincodeMatch ? 'bi-hash text-teal' : (item.area ? 'bi-geo-alt-fill text-teal' : 'bi-building text-teal');

                a.innerHTML = `
                    <div class="d-flex align-items-center gap-3">
                        <div class="loc-item-icon-circle">
                            <i class="bi ${iconClass}"></i>
                        </div>
                        <div>
                            <div class="fw-bold text-dark fs-6 loc-title-text">${highlightMatch(item.area || item.city, query)}</div>
                            <div class="text-muted small">${item.city}, ${item.state} ${item.pincode ? '• ' + item.pincode : ''}</div>
                        </div>
                    </div>
                    <div class="text-end d-flex align-items-center gap-2">
                        ${item.pincode ? `<span class="badge bg-light text-dark border small">${item.pincode}</span>` : ''}
                        <button type="button" class="btn btn-sm btn-teal-pill px-3 py-1 btn-instant-select rounded-pill small">Select</button>
                    </div>
                `;

                a.addEventListener('click', function (e) {
                    e.preventDefault();
                    const clickedSelectBtn = e.target.closest('.btn-instant-select');

                    // Apply location and center map using setView()
                    applyLocation(item, false, true);

                    // Hide suggestions container and restore popular cities
                    if (resultsContainer) resultsContainer.classList.add('d-none');
                    if (popularCitiesSec) popularCitiesSec.classList.remove('d-none');

                    // Display selected location in search input
                    if (searchInput) {
                        searchInput.value = item.formatted || item.display || item.area || item.city;
                    }

                    // Invalidate Leaflet map size to ensure tiles render immediately
                    if (leafletMap) {
                        setTimeout(() => leafletMap.invalidateSize(), 80);
                    }

                    // If user clicked the "Select" button directly, confirm and close modal
                    if (clickedSelectBtn) {
                        if (modalEl) {
                            const bsModal = bootstrap.Modal.getInstance(modalEl);
                            if (bsModal) bsModal.hide();
                        }
                        if (window.location.pathname.includes('services.php')) {
                            const currentUrl = new URL(window.location.href);
                            currentUrl.searchParams.set('location', item.city || 'Delhi');
                            if (item.pincode) currentUrl.searchParams.set('pin', item.pincode);
                            window.location.href = currentUrl.toString();
                        }
                    } else {
                        showLocationToast(`📍 Map centered on ${item.formatted || item.city}. Drag marker to adjust or click Confirm.`);
                    }
                });

                suggestionsList.appendChild(a);
            });
        }

        function renderNoResults(query) {
            if (!suggestionsList) return;
            suggestionsList.innerHTML = `
                <div class="p-3 text-center text-muted">
                    <i class="bi bi-geo-slash fs-3 text-secondary mb-2 d-block"></i>
                    <p class="mb-1 fw-bold text-dark">No direct match found for "${escapeHtml(query)}"</p>
                    <p class="small text-muted mb-2">Try searching by 6-digit PIN code (e.g. 841505) or Indian City/Area.</p>
                    <button type="button" class="btn btn-sm btn-outline-teal rounded-pill px-3" id="btnUseCustomSearchLoc">
                        Pin "${escapeHtml(query)}" on Map
                    </button>
                </div>
            `;

            const customBtn = document.getElementById('btnUseCustomSearchLoc');
            if (customBtn) {
                customBtn.addEventListener('click', function () {
                    applyLocation({
                        city: query,
                        area: query,
                        state: 'India',
                        pincode: /^\d{6}$/.test(query) ? query : '',
                        formatted: query
                    }, false, true);

                    if (resultsContainer) resultsContainer.classList.add('d-none');
                    if (popularCitiesSec) popularCitiesSec.classList.remove('d-none');
                });
            }
        }

        // Highlight matching substrings
        function highlightMatch(text, query) {
            if (!text || !query) return text || '';
            const regex = new RegExp('(' + escapeRegExp(query) + ')', 'gi');
            return escapeHtml(text).replace(regex, '<mark class="bg-warning-subtle text-dark p-0 rounded">$1</mark>');
        }

        // 2. Saved Address Chip Click (Home, Office, Other)
        document.querySelectorAll('.saved-address-chip-card').forEach(card => {
            card.addEventListener('click', function () {
                const city = this.getAttribute('data-city');
                const area = this.getAttribute('data-area') || '';
                const state = this.getAttribute('data-state') || '';
                const pin = this.getAttribute('data-pin') || '';
                const lat = this.getAttribute('data-lat') ? parseFloat(this.getAttribute('data-lat')) : null;
                const lng = this.getAttribute('data-lng') ? parseFloat(this.getAttribute('data-lng')) : null;
                const formatted = this.getAttribute('data-formatted') || `${area}, ${city}`;

                // Add active visual highlight
                document.querySelectorAll('.saved-address-chip-card').forEach(c => c.classList.remove('active-saved-card'));
                this.classList.add('active-saved-card');

                applyLocation({
                    city: city,
                    area: area,
                    state: state,
                    pincode: pin,
                    lat: lat,
                    lng: lng,
                    latitude: lat,
                    longitude: lng,
                    formatted: formatted
                }, false, true);

                if (searchInput) {
                    searchInput.value = formatted;
                }
            });
        });

        // 3. Popular City Chips Click
        document.querySelectorAll('.btn-city-chip').forEach(btn => {
            btn.addEventListener('click', function () {
                const city = this.getAttribute('data-city');
                const area = this.getAttribute('data-area') || '';
                const state = this.getAttribute('data-state') || '';
                const pin = this.getAttribute('data-pin') || '';
                const lat = this.getAttribute('data-lat') ? parseFloat(this.getAttribute('data-lat')) : null;
                const lng = this.getAttribute('data-lng') ? parseFloat(this.getAttribute('data-lng')) : null;

                document.querySelectorAll('.btn-city-chip').forEach(b => b.classList.remove('active-city'));
                this.classList.add('active-city');

                applyLocation({
                    city: city,
                    area: area,
                    state: state,
                    pincode: pin,
                    lat: lat,
                    lng: lng,
                    latitude: lat,
                    longitude: lng,
                    formatted: (area && area !== city) ? `${area}, ${city}` : city
                }, false, true);

                if (searchInput) {
                    searchInput.value = city;
                }
            });
        });

        // 4. Browser Geolocation API ("Detect My Current Location")
        if (gpsBtn) {
            const defaultCircleHtml = gpsTargetCircle ? gpsTargetCircle.innerHTML : '<i class="bi bi-crosshair fs-5"></i>';

            gpsBtn.addEventListener('click', function () {
                hideAlert();

                if (!navigator.geolocation) {
                    showAlert('Geolocation is not supported by your browser. Please search your city or PIN code manually below.');
                    if (searchInput) searchInput.focus();
                    return;
                }

                // 1. Show loading indicator and animate radar
                gpsBtn.disabled = true;
                gpsBtn.classList.add('btn-gps-loading');
                if (gpsTargetCircle) {
                    gpsTargetCircle.innerHTML = '<div class="spinner-border spinner-border-sm text-teal" role="status"><span class="visually-hidden">Loading...</span></div>';
                }
                if (gpsMainText) gpsMainText.textContent = 'Requesting GPS permission...';
                if (gpsSubText) gpsSubText.textContent = 'Please tap "Allow" on your browser location prompt';

                // 2. Request single GPS fix (no continuous tracking)
                navigator.geolocation.getCurrentPosition(
                    function (position) {
                        const lat = position.coords.latitude;
                        const lng = position.coords.longitude;

                        activeCoordinates.lat = lat;
                        activeCoordinates.lng = lng;

                        if (gpsMainText) gpsMainText.textContent = 'Pinpointing your doorstep...';
                        if (gpsSubText) gpsSubText.textContent = `Reverse geocoding coordinates (${lat.toFixed(4)}, ${lng.toFixed(4)})...`;

                        // Center Leaflet Map immediately on real coordinates using setView()
                        if (leafletMap) {
                            leafletMap.setView([lat, lng], 16);
                            leafletMap.invalidateSize();
                            if (leafletMarker) {
                                leafletMarker.setLatLng([lat, lng]);
                            }
                        }

                        // Call server-side secure reverse geocoding API
                        fetch(getApiUrl(`reverse-geocode.php?lat=${encodeURIComponent(lat)}&lng=${encodeURIComponent(lng)}`))
                            .then(response => {
                                if (!response.ok) {
                                    return response.json().then(data => { throw new Error(data.message || 'Reverse geocoding failed.'); });
                                }
                                return response.json();
                            })
                            .then(res => {
                                // Reset button state
                                gpsBtn.disabled = false;
                                gpsBtn.classList.remove('btn-gps-loading');
                                if (gpsTargetCircle) {
                                    gpsTargetCircle.innerHTML = '<i class="bi bi-check2-circle fs-5 text-success"></i>';
                                    setTimeout(() => { if (gpsTargetCircle) gpsTargetCircle.innerHTML = defaultCircleHtml; }, 2500);
                                }
                                if (gpsMainText) gpsMainText.textContent = 'Detect My Current Location';
                                if (gpsSubText) gpsSubText.textContent = 'Automatically pinpoint your exact doorstep coordinates';

                                if (res.success && res.location) {
                                    const loc = res.location;
                                    loc.lat = lat;
                                    loc.lng = lng;
                                    loc.latitude = lat;
                                    loc.longitude = lng;

                                    applyLocation(loc, false, true);

                                    // Display nearby providers count in notification if available
                                    let toastMsg = '📍 Live GPS Doorstep Set: ' + (loc.formatted || loc.city);
                                    if (res.nearby_providers_count !== undefined && res.nearby_providers_count > 0) {
                                        toastMsg += ` • ${res.nearby_providers_count} verified provider${res.nearby_providers_count > 1 ? 's' : ''} nearby!`;
                                    }
                                    showLocationToast(toastMsg);
                                } else {
                                    showAlert(res.message || 'Unable to identify address from GPS coordinates. Please select your area on the map or search manually.');
                                }
                            })
                            .catch(err => {
                                gpsBtn.disabled = false;
                                gpsBtn.classList.remove('btn-gps-loading');
                                if (gpsTargetCircle) gpsTargetCircle.innerHTML = defaultCircleHtml;
                                if (gpsMainText) gpsMainText.textContent = 'Detect My Current Location';
                                if (gpsSubText) gpsSubText.textContent = 'Automatically pinpoint your exact doorstep coordinates';
                                showAlert(err.message || 'Unable to contact reverse geocoding service. Please search manually.');
                            });
                    },
                    function (error) {
                        gpsBtn.disabled = false;
                        gpsBtn.classList.remove('btn-gps-loading');
                        if (gpsTargetCircle) gpsTargetCircle.innerHTML = defaultCircleHtml;
                        if (gpsMainText) gpsMainText.textContent = 'Detect My Current Location';
                        if (gpsSubText) gpsSubText.textContent = 'Automatically pinpoint your exact doorstep coordinates';

                        let friendlyMsg = '';
                        switch (error.code) {
                            case error.PERMISSION_DENIED:
                                friendlyMsg = '⚠️ Location permission denied. Please allow location access in your browser address bar icon, or search manually below.';
                                break;
                            case error.POSITION_UNAVAILABLE:
                                friendlyMsg = '⚠️ GPS signal unavailable. Please ensure your device location is switched on, or search manually below.';
                                break;
                            case error.TIMEOUT:
                                friendlyMsg = '⚠️ GPS request timed out. Please try clicking again or search manually below.';
                                break;
                            default:
                                friendlyMsg = '⚠️ An unexpected error occurred while reading GPS position. Please search manually below.';
                        }
                        showAlert(friendlyMsg);
                        if (searchInput) {
                            searchInput.focus();
                            searchInput.classList.add('border-warning');
                            setTimeout(() => searchInput.classList.remove('border-warning'), 2500);
                        }
                    },
                    {
                        enableHighAccuracy: true,
                        timeout: 12000,
                        maximumAge: 0
                    }
                );
            });
        }

        // Floating Toast Alert notification
        function showLocationToast(message) {
            let toastEl = document.getElementById('hsLocationToast');
            if (!toastEl) {
                toastEl = document.createElement('div');
                toastEl.id = 'hsLocationToast';
                toastEl.className = 'position-fixed bottom-0 end-0 p-3';
                toastEl.style.zIndex = '9999';
                toastEl.innerHTML = `
                    <div class="toast align-items-center text-white bg-dark border-0 rounded-4 shadow-lg" role="alert" aria-live="assertive" aria-atomic="true">
                        <div class="d-flex">
                            <div class="toast-body small fw-semibold">
                                ${message}
                            </div>
                            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                        </div>
                    </div>
                `;
                document.body.appendChild(toastEl);
            } else {
                toastEl.querySelector('.toast-body').textContent = message;
            }

            const bsToast = new bootstrap.Toast(toastEl.querySelector('.toast'), { delay: 3500 });
            bsToast.show();
        }
    });
})();
