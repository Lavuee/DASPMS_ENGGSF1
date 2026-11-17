<?php
require_once __DIR__ . '/../../core/auth.php';
require_once __DIR__ . '/../components/auth_page.php';

/*
    Email verification by code. The verification email carries a 6-digit code as
    well as the link; typing the code here works from any device, including when
    the email is read on a phone that cannot open a localhost link.
    The address comes from the session (set at sign up, log in or "Send a new code"), so it is not typed again.

    If the customer verifies with the link instead (usually in a new tab), this page notices within a few
    seconds (controllers/VerificationStatusController.php), shows "Your email is verified" and goes to
    the login page after a 5-second countdown.
*/
$email = (string)($_SESSION['verify_email'] ?? '');

// "juan@gmail.com" -> "j•••@gmail.com"
function maskVerifyEmail($email) {
    $at = strpos($email, '@');
    if ($at === false || $at === 0) {
        return $email;
    }
    return mb_substr($email, 0, 1) . '•••' . substr($email, $at);
}

// Seconds left before "Send a new code" can be pressed again (AuthController::RESEND_COOLDOWN_SECONDS = 60)
$cooldown = max(0, 60 - (time() - intval($_SESSION['resend_at'] ?? 0)));

if ($email === '') {
    renderAuthPageStart('Verify Email', 'Enter your code', 'Your session ended. Enter your email to get a new code.');
    ?>
        <a href="resend_verification.php" class="auth-submit">Get a new code</a>
    <?php
    renderAuthPageEnd();
    return;
}

renderAuthPageStart('Verify Email', 'Enter your code', 'We emailed you a 6-digit code. Enter it below to verify your account. It may take a minute to arrive, so also check your Spam folder.');
?>
        <?php // Shown when the email gets verified (for example with the link in another tab) ?>
        <?php // The whole card turns into this once the email is verified (same look as the "done" pop-up) ?>
        <div class="auth-verified" data-verified-box role="status" aria-live="polite" hidden>
            <span class="auth-verified-check" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="32" height="32" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.2 4.2L19 7"/></svg>
            </span>
            <h2 class="auth-verified-title">Email verified</h2>
            <p class="auth-verified-email"><?= authEscape(maskVerifyEmail($email)) ?></p>
            <p class="auth-verified-text">Your account is ready. You can now log in to DASPMS.</p>
            <div class="auth-verified-bar" aria-hidden="true"><span data-verified-bar></span></div>
            <p class="auth-verified-count">Taking you to log in in <span data-verified-count>5</span>s</p>
            <a href="login.php" class="auth-submit">Go to log in now</a>
        </div>

        <div data-verify-pending>
            <p class="auth-sent-to">
                Code sent to <strong><?= authEscape(maskVerifyEmail($email)) ?></strong>
                <a href="resend_verification.php" class="auth-text-link auth-small-text">Not you? Use another email</a>
            </p>

            <form action="../../controllers/AuthController.php" method="POST" class="auth-form" data-auth-form novalidate>
                <?= csrfField() ?>
                <input type="hidden" name="action" value="verify_code">
                <input type="hidden" name="email" value="<?= authEscape($email) ?>">

                <div class="auth-field">
                    <label class="auth-label" for="code">6-digit code</label>
                    <input type="text" id="code" name="code" class="auth-input" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="\d{6}" required data-check="code" data-required-message="Enter the 6-digit code from the email." autofocus>
                </div>

                <button type="submit" class="auth-submit" data-loading-text="Verifying…">Verify my email</button>
            </form>

            <form action="../../controllers/AuthController.php" method="POST" class="auth-switch">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="resend_verification">
                <input type="hidden" name="email" value="<?= authEscape($email) ?>">
                <span>Didn't get it?</span>
                <button type="submit" class="auth-text-link auth-link-button" data-label="Send a new code"<?= $cooldown > 0 ? ' data-cooldown="' . $cooldown . '" disabled' : '' ?>>Send a new code<?= $cooldown > 0 ? ' (' . $cooldown . 's)' : '' ?></button>
            </form>
        </div>

        <script>
        // Checks every 3 seconds (and when the tab is shown again) whether the email was verified,
        // e.g. with the link in the email. Then: message, 5-second countdown, and on to the login page.
        (function () {
            const box = document.querySelector('[data-verified-box]');
            const pending = document.querySelector('[data-verify-pending]');
            let done = false;
            let timer = null;

            function showVerified() {
                if (done) return;
                done = true;
                clearInterval(timer);
                pending.querySelectorAll('button, input').forEach(function (el) { el.disabled = true; });
                pending.hidden = true;
                // The card now says one thing: hide "Enter your code", its intro and "Account created…"
                // ("Account help" and "Back to log in" go too: the orange button is the one way forward)
                document.querySelectorAll('.auth-kicker, .auth-title, .auth-intro, .auth-alert, .auth-card > .auth-switch').forEach(function (el) { el.style.display = 'none'; });
                box.hidden = false;
                const bar = box.querySelector('[data-verified-bar]');
                void bar.offsetWidth; // start the 5-second fill
                bar.classList.add('is-running');

                let left = 5;
                const count = box.querySelector('[data-verified-count]');
                const tick = setInterval(function () {
                    left -= 1;
                    count.textContent = left;
                    if (left <= 0) {
                        clearInterval(tick);
                        window.location.href = 'login.php';
                    }
                }, 1000);
            }

            function check() {
                if (done || document.hidden) return;
                fetch('../../controllers/VerificationStatusController.php', { credentials: 'same-origin', cache: 'no-store' })
                    .then(function (r) { return r.ok ? r.json() : { verified: false }; })
                    .then(function (data) { if (data.verified) showVerified(); })
                    .catch(function () {});
            }

            timer = setInterval(check, 3000);
            document.addEventListener('visibilitychange', check);
            window.addEventListener('focus', check);
            check();
        })();
        </script>
<?php renderAuthPageEnd(); ?>
