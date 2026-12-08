<?php
if (!isset($user) || $user['role'] !== 'admin') {
    return;
}
$adminSection ??= 'overview';
$adminSectionLinks ??= [
    'overview' => 'Overview',
    'announcements' => 'Announcements',
    'fees-payments' => 'Fees & payments',
    'expenses' => 'Expenses',
    'resident-requests' => 'Resident Requests',
    'subdivision-map' => 'Subdivision Map',
];
$announcements ??= [];
$pendingResidents ??= [];
$pendingPayments ??= [];
$expenses ??= [];
$subdivisionLots ??= [];
$approvedResidents ??= 0;
$subdivisionBlocks = array_values(array_unique(array_column($subdivisionLots, 'block_no')));
?>
<section class="page-view <?= $page === 'admin' ? '' : 'hidden' ?>" id="page-admin" aria-labelledby="admin-title" aria-hidden="<?= $page !== 'admin' ? 'true' : 'false' ?>">
    <div class="page-heading"><div><span class="eyebrow">HOA MANAGEMENT</span><h1 id="admin-title"><?= e($adminSectionLinks[$adminSection]) ?></h1></div></div>
    <nav class="admin-section-nav" aria-label="HOA management sections">
        <?php foreach ($adminSectionLinks as $sectionKey => $sectionLabel): ?>
            <a class="<?= $adminSection === $sectionKey ? 'active' : '' ?>" href="index.php?page=admin&amp;section=<?= e($sectionKey) ?>" <?= $adminSection === $sectionKey ? 'aria-current="page"' : '' ?>><?= e($sectionLabel) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($adminSection === 'announcements'): ?>
    <div class="admin-section-stack">
        <section class="admin-card">
            <h2>Post an announcement</h2>
            <form method="post" action="index.php?action=create-announcement" class="admin-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <label for="announcement-title">Announcement title</label><input id="announcement-title" name="title" maxlength="200" required>
                <label for="announcement-body">Message</label><textarea id="announcement-body" name="body" rows="3" maxlength="10000" required></textarea>
                <label class="admin-checkbox" for="announcement-pinned"><input id="announcement-pinned" name="is_pinned" type="checkbox" value="1"> Pin this announcement</label>
                <button class="button button-primary" type="submit">Publish announcement</button>
            </form>
        </section>
        <section class="admin-card admin-announcements">
            <h2>Previous announcements <span><?= count($announcements) ?></span></h2>
            <?php if ($announcements === []): ?>
                <p class="muted-copy">No announcements have been published yet.</p>
            <?php endif; ?>
            <?php foreach ($announcements as $announcement): ?>
                <article class="admin-announcement-row">
                    <div class="admin-announcement-heading">
                        <strong><?= e($announcement['title']) ?></strong>
                        <small>
                            <?= e(date('M j, Y · g:i a', strtotime($announcement['created_at']))) ?>
                            · <?= e($announcement['full_name']) ?>
                            · <?= (bool) $announcement['is_archived'] ? 'Archived' : 'Published' ?>
                            <?= (bool) $announcement['is_pinned'] ? ' · Pinned' : '' ?>
                        </small>
                    </div>
                    <p><?= nl2br(e($announcement['body'])) ?></p>
                </article>
            <?php endforeach; ?>
        </section>
    </div>
    <?php elseif ($adminSection === 'fees-payments'): ?>
    <div class="admin-section-stack">
        <section class="admin-card">
            <h2>Create a fee</h2>
            <form method="post" action="index.php?action=create-fee" class="admin-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <label for="fee-title">Fee title</label><input id="fee-title" name="title" maxlength="150" required>
                <label for="fee-description">Description</label><textarea id="fee-description" name="description" rows="2"></textarea>
                <div class="admin-form-row"><div><label for="fee-amount">Amount (PHP)</label><input id="fee-amount" name="amount" type="number" min="0.01" step="0.01" required></div>
                    <div><label for="fee-type">Type</label><select id="fee-type" name="type"><option value="monthly">Monthly</option><option value="special">Special</option></select></div></div>
                <label for="fee-due-date">Due date</label><input id="fee-due-date" name="due_date" type="date" required>
                <button class="button button-primary" type="submit">Create fee</button>
            </form>
        </section>
        <section class="admin-card admin-list-card">
            <h2>Payments awaiting review <span><?= count($pendingPayments) ?></span></h2>
            <?php if ($pendingPayments === []): ?><p class="muted-copy">No payments are awaiting review.</p><?php endif; ?>
            <?php foreach ($pendingPayments as $payment): ?><div class="admin-row payment-review-row">
                <div><strong><?= e($payment['title']) ?> · ₱<?= number_format((float) $payment['amount'], 2) ?></strong><small><?= e($payment['full_name']) ?> · <?= e($payment['house_no']) ?> · <?= e($payment['method']) ?><?= $payment['reference_no'] ? ' · Ref ' . e($payment['reference_no']) : '' ?></small>
                    <?php if ($payment['proof_image']): ?><a href="index.php?action=receipt&amp;id=<?= (int) $payment['id'] ?>" target="_blank" rel="noopener">View receipt</a><?php endif; ?></div>
                <form method="post" action="index.php?action=review-payment" class="review-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="payment_id" value="<?= (int) $payment['id'] ?>">
                    <input type="text" name="remarks" maxlength="2000" placeholder="Optional note">
                    <button class="button button-primary" name="status" value="verified" type="submit">Verify</button><button class="button button-logout" name="status" value="rejected" type="submit">Reject</button>
                </form>
            </div><?php endforeach; ?>
        </section>
    </div>
    <?php elseif ($adminSection === 'expenses'): ?>
    <div class="admin-section-stack">
        <section class="admin-card">
            <h2>Record an expense</h2>
            <form method="post" action="index.php?action=create-expense" class="admin-form" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <label for="expense-description">Description</label><input id="expense-description" name="description" maxlength="10000" required>
                <div class="admin-form-row"><div><label for="expense-amount">Amount (PHP)</label><input id="expense-amount" name="amount" type="number" min="0.01" step="0.01" required></div>
                    <div><label for="expense-category">Category</label><input id="expense-category" name="category" maxlength="100" required></div></div>
                <label for="expense-date">Expense date</label><input id="expense-date" name="expense_date" type="date" required>
                <label for="expense-receipt">Receipt (optional)</label><input id="expense-receipt" name="receipt_image" type="file" accept="image/jpeg,image/png,image/webp,application/pdf">
                <button class="button button-primary" type="submit">Record expense</button>
            </form>
        </section>
        <section class="admin-card admin-list-card">
            <h2>Expense history</h2>
            <?php if ($expenses === []): ?><p class="muted-copy">No expenses recorded.</p><?php endif; ?>
            <?php foreach ($expenses as $expense): ?><div class="history-row"><span><strong><?= e($expense['description']) ?></strong><small><?= e($expense['category']) ?> · <?= e(date('M j, Y', strtotime($expense['expense_date']))) ?> · <?= e($expense['full_name']) ?></small></span><strong>₱<?= number_format((float) $expense['amount'], 2) ?></strong></div><?php endforeach; ?>
        </section>
    </div>
    <?php endif; ?>

    <?php if ($adminSection === 'subdivision-map'): ?>
    <section class="admin-card subdivision-card">
        <div class="subdivision-card-header">
            <div><span class="eyebrow">SITE MAP</span><h2>Greenside subdivision plan</h2></div>
            <div class="map-tools">
                <form class="map-lot-search" id="map-lot-search-form">
                    <label class="sr-only" for="map-lot-search">Find a block and lot</label>
                    <input id="map-lot-search" type="search" placeholder="Find Block 2, Lot 15" autocomplete="off">
                    <button type="submit">Find</button>
                </form>
                <div class="map-controls" aria-label="Map controls">
                    <button type="button" id="map-zoom-out" aria-label="Zoom out">−</button>
                    <button type="button" id="map-zoom-reset">Reset</button>
                    <button type="button" id="map-zoom-in" aria-label="Zoom in">＋</button>
                </div>
            </div>
        </div>
        <div class="map-filter-row" aria-label="Subdivision map filters">
            <label for="map-filter-block">Block</label>
            <select id="map-filter-block">
                <option value="all">All blocks</option>
                <?php foreach ($subdivisionBlocks as $blockNo): ?>
                    <option value="<?= (int) $blockNo ?>">Block <?= (int) $blockNo ?></option>
                <?php endforeach; ?>
            </select>
            <label for="map-filter-occupancy">Occupancy</label>
            <select id="map-filter-occupancy">
                <option value="all">All occupancy</option>
                <option value="owner-occupied">Owner-occupied</option>
                <option value="rented">Rented</option>
                <option value="vacant">Vacant</option>
            </select>
            <label for="map-filter-residents">Resident accounts</label>
            <select id="map-filter-residents">
                <option value="all">Any account status</option>
                <option value="approved">Approved</option>
                <option value="pending">Pending</option>
                <option value="none">No resident accounts</option>
            </select>
            <label for="map-filter-dues">Dues</label>
            <select id="map-filter-dues">
                <option value="all">All dues statuses</option>
                <option value="paid">Paid</option>
                <option value="pending">Pending</option>
                <option value="overdue">Overdue</option>
                <option value="none">No demo dues data</option>
            </select>
            <button type="button" id="map-filters-reset">Reset filters</button>
            <span id="map-filter-summary" aria-live="polite">Showing all lots.</span>
        </div>
        <div class="map-legend" aria-label="Map legend">
            <span><i class="map-legend-swatch paid"></i>Paid</span>
            <span><i class="map-legend-swatch pending"></i>Pending</span>
            <span><i class="map-legend-swatch overdue"></i>Overdue</span>
            <span><i class="map-legend-swatch"></i>No demo dues data</span>
        </div>
        <div class="subdivision-map">
            <div class="subdivision-map-canvas" id="subdivision-map-canvas"
                data-lots="<?= e(json_encode($subdivisionLots, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>"
                aria-label="Interactive Greenside subdivision map">
                <div class="map-loading">Loading subdivision plan…</div>
            </div>
        </div>
        <div class="map-selection" id="map-selection" aria-live="polite">
            <p id="map-selection-summary">Select a lot to view its record. Search by block and lot, for example 2-15.</p>
            <ul id="map-selection-users"></ul>
            <a id="map-selection-details" class="button button-primary" href="#" hidden>Open full lot details</a>
        </div>
    </section>
    <?php elseif ($adminSection === 'resident-requests'): ?>

    <section class="admin-card admin-list-card">
        <h2>Resident requests <span><?= count($pendingResidents) ?></span></h2>
        <?php if ($pendingResidents === []): ?><p class="muted-copy">There are no resident requests awaiting review.</p><?php endif; ?>
            <?php foreach ($pendingResidents as $resident): ?><div class="admin-row">
                <div><strong><?= e($resident['full_name']) ?></strong><small><?= e($resident['email']) ?> · <?= e($resident['house_no']) ?> · <?= e(ucfirst($resident['occupancy_type'])) ?></small>
                    <?php if ($resident['ownership_proof']): ?><a href="index.php?action=ownership-proof&amp;id=<?= (int) $resident['id'] ?>" target="_blank" rel="noopener">View ownership proof</a><?php endif; ?>
                </div>
                <form method="post" action="index.php?action=approve-resident"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="user_id" value="<?= (int) $resident['id'] ?>"><input type="hidden" name="status" value="approved"><button class="button button-primary" type="submit">Approve</button></form>
                <form method="post" action="index.php?action=approve-resident"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="user_id" value="<?= (int) $resident['id'] ?>"><input type="hidden" name="status" value="rejected"><button class="button button-logout" type="submit">Reject</button></form>
            </div><?php endforeach; ?>
    </section>
    <?php elseif ($adminSection === 'overview'): ?>

    <div class="admin-card admin-analytics">
        <div class="admin-analytics-grid">
            <div class="admin-analytics-item"><span class="analytics-card-heading">Approved Residents</span><span class="analytics-card-data">Currently Approved Accounts: <?= (int) $approvedResidents ?></span><span class="analytics-card-data">Awaiting Approval: <?= count($pendingResidents) ?></span></div>
            <div class="admin-analytics-item"><span class="analytics-card-heading">Monthly Fees</span><span class="analytics-card-data">Expected Amount:</span><span class="analytics-card-data">Current Total:</span></div>
            <div class="admin-analytics-item"><span class="analytics-card-heading">Monthly Community Activity</span><span class="analytics-card-data">Announcements:</span><span class="analytics-card-data">Concerns:</span><span class="analytics-card-data">Suggestions:</span></div>
            <div class="admin-analytics-item"></div>
        </div>
    </div>
    <?php endif; ?>
</section>
