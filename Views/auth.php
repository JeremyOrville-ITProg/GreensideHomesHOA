<?php
$isRegister = $page === 'register';
$title = $isRegister ? 'Create a resident account' : 'Sign in to your account';
$propertyLotsByBlock = property_lots_by_block();
$reservedHomeownerAddresses ??= [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#13734c">
    <title><?= e($title) ?> | Greenside Homes</title>
    <link rel="icon" type="image/jpeg" href="Assets/logogreenside.jpg">
    <link rel="stylesheet" href="Assets/style.css">
</head>
<body class="auth-page">
    <main class="auth-layout">
        <section class="auth-welcome" aria-label="Greenside Homes community">
            <a class="auth-logo-link" href="index.php" aria-label="Greenside Homes">
                <img class="auth-logo" src="Assets/logogreenside.jpg" alt="Greenside Homes Homeowners Association logo">
            </a>
            <p class="auth-eyebrow">GREENSIDE HOMES RESIDENT PORTAL</p>
            <h2>Your community,<br>all in one place.</h2>
            <p class="auth-welcome-copy">Stay connected with your neighbors, keep up with community updates, and manage your HOA bills with ease.</p>
            <div class="auth-benefits" aria-label="Portal features">
                <span><i aria-hidden="true">✓</i> Community updates</span>
                <span><i aria-hidden="true">✓</i> Bills and payments</span>
                <span><i aria-hidden="true">✓</i> Resident support</span>
            </div>
            <span class="auth-decoration auth-decoration-one" aria-hidden="true"></span>
            <span class="auth-decoration auth-decoration-two" aria-hidden="true"></span>
        </section>

        <section class="auth-panel" aria-labelledby="auth-title">
            <a class="auth-mobile-brand" href="index.php">
                <img src="Assets/logogreenside.jpg" alt="">
                <span><strong>Greenside Homes</strong><small>RESIDENT PORTAL</small></span>
            </a>
            <div class="auth-heading">
                <p class="auth-form-eyebrow"><?= $isRegister ? 'JOIN YOUR COMMUNITY' : 'WELCOME BACK' ?></p>
                <h1 id="auth-title"><?= e($isRegister ? 'Create your account' : 'Sign in') ?></h1>
                <p><?= $isRegister ? 'Request access to your Greenside Homes resident portal.' : 'Sign in to stay up to date with Greenside Homes.' ?></p>
            </div>
            <?php if ($flashMessage): ?>
                <div class="notice notice-<?= e($flashMessage['type']) ?>" role="status"><?= e($flashMessage['message']) ?></div>
            <?php endif; ?>

            <form class="auth-form" method="post" action="index.php?action=<?= $isRegister ? 'register' : 'login' ?>"<?= $isRegister ? ' enctype="multipart/form-data"' : '' ?>>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <?php if ($isRegister): ?>
                    <label for="full-name">Full name</label>
                    <input id="full-name" name="full_name" type="text" maxlength="150" autocomplete="name" placeholder="Your full name" required>
                <?php endif; ?>
                <label for="email">Email address</label>
                <input id="email" name="email" type="email" maxlength="254" autocomplete="email" placeholder="you@example.com" required>
                <?php if ($isRegister): ?>
                    <label for="occupancy-type">Account type</label>
                    <select id="occupancy-type" name="occupancy_type" required>
                        <option value="">Select homeowner or tenant</option>
                        <option value="homeowner">Homeowner</option>
                        <option value="tenant">Tenant</option>
                    </select>
                    <label for="phone">Phone <span>(optional)</span></label>
                    <input id="phone" name="phone" type="tel" maxlength="32" autocomplete="tel" placeholder="Your phone number">
                    <div class="auth-form-address-field hidden" id="ownership-proof-section">
                        <label for="ownership-proof">Proof of ownership (required)</label>
                        <input id="ownership-proof" name="ownership_proof" type="file" accept="image/jpeg,image/png,image/webp,application/pdf">
                        <p class="auth-field-hint">JPG, PNG, WebP, or PDF · Up to 5 MB. Only HOA administrators can review this file.</p>
                    </div>
                    <div class="auth-form-address-row">
                        <div class="auth-form-address-field">
                            <label for="block-no">Block</label>
                            <select id="block-no" name="block_no" required data-lots="<?= e(json_encode($propertyLotsByBlock, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>" data-reserved-addresses="<?= e(json_encode($reservedHomeownerAddresses, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>">
                                <option value="">Select a block</option>
                                <?php foreach ($propertyLotsByBlock as $blockNo => $lotNumbers): ?>
                                    <option value="<?= (int) $blockNo ?>">Block <?= (int) $blockNo ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="auth-form-address-field">
                            <label for="lot-no">Lot</label>
                            <select id="lot-no" name="lot_no" required disabled>
                                <option value="">Select a block first</option>
                            </select>
                        </div>
                    </div>
                    <p class="auth-field-hint">Homeowner registrations reserve the selected lot. Tenant accounts can still use the same address.</p>
                    <label for="registration-code">Block and Lot registration code</label>
                    <input id="registration-code" name="registration_code" type="text" minlength="16" maxlength="16" pattern="[A-Fa-f0-9]{16}" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="Enter the code from your homeowner or admin" required>
                    <p class="auth-field-hint">The code must match your selected lot, can be used once, and expires after 24 hours. Your account still needs approval.</p>
                <?php endif; ?>
                <label for="password">Password</label>
                <input id="password" name="password" type="password" minlength="<?= $isRegister ? '10' : '1' ?>" maxlength="200" autocomplete="<?= $isRegister ? 'new-password' : 'current-password' ?>" placeholder="<?= $isRegister ? 'At least 10 characters' : 'Enter your password' ?>" required>
                <?php if ($isRegister): ?><p class="auth-field-hint">Use at least 10 characters. Your account will need HOA administrator approval.</p><?php endif; ?>
                <button class="button button-primary auth-submit" type="submit"><?= $isRegister ? 'Request account' : 'Sign in to your account' ?></button>
            </form>

            <p class="auth-switch">
                <?= $isRegister ? 'Already have an account?' : 'New to Greenside Homes?' ?>
                <a href="index.php?action=<?= $isRegister ? 'login' : 'register' ?>"><?= $isRegister ? 'Sign in' : 'Create an account' ?></a>
            </p>
            <p class="auth-note"><span aria-hidden="true">▣</span> Your resident account is protected and only accessible to you.</p>
            <p class="auth-copyright">Greenside Homes Homeowners Association</p>
        </section>
    </main>
    <?php if ($isRegister): ?>
        <script>
            (() => {
                const occupancyType = document.getElementById('occupancy-type');
                const proofSection = document.getElementById('ownership-proof-section');
                const proofInput = document.getElementById('ownership-proof');
                const blockSelect = document.getElementById('block-no');
                const lotSelect = document.getElementById('lot-no');
                if (!occupancyType || !proofSection || !proofInput || !blockSelect || !lotSelect) return;

                const lotsByBlock = JSON.parse(blockSelect.dataset.lots);
                const reservedAddresses = JSON.parse(blockSelect.dataset.reservedAddresses);
                const updateOwnershipProof = () => {
                    const isHomeowner = occupancyType.value === 'homeowner';
                    proofSection.classList.toggle('hidden', !isHomeowner);
                    proofInput.required = isHomeowner;
                    if (!isHomeowner) proofInput.value = '';
                };
                const updateLots = () => {
                    const block = blockSelect.value;
                    const lots = lotsByBlock[block] || [];
                    const availableLots = occupancyType.value === 'homeowner'
                        ? lots.filter((lot) => !reservedAddresses.includes(`Block ${block}, Lot ${lot}`))
                        : lots;
                    lotSelect.replaceChildren(new Option('Select a lot', ''));
                    availableLots.forEach((lot) => lotSelect.add(new Option(`Lot ${lot}`, String(lot))));
                    lotSelect.disabled = availableLots.length === 0;
                };
                occupancyType.addEventListener('change', () => {
                    updateOwnershipProof();
                    updateLots();
                });
                blockSelect.addEventListener('change', updateLots);
                updateOwnershipProof();
            })();
        </script>
    <?php endif; ?>
</body>
</html>
