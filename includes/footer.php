<?php
/**
 * Master Footer Layout Partial
 * HomeServices Booking Marketplace - Matching Reference Design
 */
?>
</main>

<footer id="footer-contact" class="footer-dark-navy mt-auto">
    <div class="container">
        <div class="row g-4 mb-4">
            <!-- Col 1: Brand & Socials -->
            <div class="col-lg-3 col-md-6">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <div class="brand-house-icon">
                        <i class="bi bi-house-door-fill"></i>
                    </div>
                    <div class="brand-text-block">
                        <span class="brand-main-name hs-inverse-ink">HomeServices</span>
                        <span class="brand-main-tagline hs-gold-light-ink">Book &bull; Relax &bull; Get It Done</span>
                    </div>
                </div>
                <p class="hs-inverse-muted pe-lg-3 mb-3">
                    Your trusted partner for home services. Quality service. Trusted professionals.
                </p>
                <div class="d-flex gap-2">
                    <a href="#" class="footer-social-icon" aria-label="Facebook"><i class="bi bi-facebook"></i></a>
                    <a href="#" class="footer-social-icon" aria-label="Instagram"><i class="bi bi-instagram"></i></a>
                    <a href="#" class="footer-social-icon" aria-label="YouTube"><i class="bi bi-youtube"></i></a>
                    <a href="#" class="footer-social-icon" aria-label="LinkedIn"><i class="bi bi-linkedin"></i></a>
                </div>
            </div>

            <!-- Col 2: Popular Services -->
            <div class="col-lg-2 col-md-6 col-6">
                <h2 class="footer-col-heading">Popular Services</h2>
                <ul class="list-unstyled mb-0 d-flex flex-column gap-2">
                    <li><a href="<?= url('services.php?category=electrician') ?>">Electrician</a></li>
                    <li><a href="<?= url('services.php?category=plumber') ?>">Plumber</a></li>
                    <li><a href="<?= url('services.php?category=ac-repair') ?>">AC Repair</a></li>
                    <li><a href="<?= url('services.php?category=cleaner') ?>">Cleaner</a></li>
                </ul>
            </div>

            <!-- Col 3: For Professionals -->
            <div class="col-lg-2 col-md-6 col-6">
                <h2 class="footer-col-heading">For Professionals</h2>
                <ul class="list-unstyled mb-0 d-flex flex-column gap-2">
                    <li><a href="<?= url('register.php?role=provider') ?>">Join as a Service Partner</a></li>
                    <li><a href="<?= url('login.php') ?>">Partner Sign In</a></li>
                    <li><a href="<?= url('#how-it-works') ?>">How It Works</a></li>
                    <li><a href="<?= url('database/install.php') ?>">System Installer</a></li>
                </ul>
            </div>

            <!-- Col 4: Customer Support -->
            <div class="col-lg-2 col-md-6 col-6">
                <h2 class="footer-col-heading">Customer Support</h2>
                <ul class="list-unstyled mb-0 d-flex flex-column gap-2">
                    <li><a href="#">Help Center</a></li>
                    <li><a href="<?= url('#footer-contact') ?>">Contact Us</a></li>
                    <li><a href="#">FAQs</a></li>
                    <li><a href="<?= url('login.php') ?>">Track Booking</a></li>
                </ul>
            </div>

            <!-- Col 5: Contact Us -->
            <div class="col-lg-3 col-md-6 col-6">
                <h2 class="footer-col-heading">Contact Us</h2>
                <ul class="list-unstyled mb-0 d-flex flex-column gap-2 hs-inverse-muted">
                    <li class="d-flex align-items-center gap-2">
                        <i class="bi bi-telephone hs-inverse-ink" aria-hidden="true"></i>
                        <span class="hs-inverse-ink">+91 98765 43210</span>
                    </li>
                    <li class="d-flex align-items-center gap-2">
                        <i class="bi bi-envelope hs-inverse-ink" aria-hidden="true"></i>
                        <span>support@homeservices.in</span>
                    </li>
                    <li class="d-flex align-items-center gap-2">
                        <i class="bi bi-geo-alt hs-inverse-ink" aria-hidden="true"></i>
                        <span>Delhi, NCR</span>
                    </li>
                </ul>
            </div>
        </div>

        <!-- Footer Bottom Bar -->
        <div class="footer-bottom-row d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
            <div></div>
            <div class="text-md-end text-center">
                <div class="mb-1">
                    <a href="#" class="me-2">Privacy Policy</a> |
                    <a href="#" class="mx-2">Terms of Service</a> |
                    <a href="#" class="ms-2">Security &amp; Guarantee</a>
                </div>
                <div>
                    &copy; <?= date('Y') ?> HomeServices. All rights reserved.
                </div>
            </div>
        </div>
    </div>
</footer>

<!-- Reusable Smart Location Selector Modal -->
<?php require_once INCLUDES_PATH . '/location_modal.php'; ?>

<!-- Bootstrap 5 JavaScript Bundle with Popper -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<!-- Leaflet Interactive Maps JS -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<!-- Application Custom Scripts -->
<script src="<?= asset('js/script.js') ?>"></script>
<script src="<?= asset('js/location.js') ?>"></script>
</body>
</html>
