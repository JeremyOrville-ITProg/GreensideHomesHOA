<?php
if (!isset($user) || $user['role'] !== 'admin') {
    return;
}
$adminSection ??= 'overview';
$adminSectionLinks ??= [
    'overview' => 'Overview',
    'community-requests' => 'Request tracking',
    'announcements' => 'Announcements',
    'fees-payments' => 'Fees & payments',
    'expenses' => 'Expenses',
    'subdivision-map' => 'Subdivision map',
    'resident-requests' => 'Resident requests',
];
$announcements ??= [];
$announcementFeeOptions ??= [];
$pendingResidents ??= [];
$pendingPayments ??= [];
$reviewedPayments ??= [];
$expenses ??= [];
$subdivisionLots ??= [];
$adminReport ??= [];
$communityExpenseCategories ??= [];
$communityRequests ??= [];
$adminAssignees ??= [];
$registrationCodes ??= [];
$registrationCodeStatus ??= static function (array $code): array {
    if (!empty($code['revoked_at']) || (($code['status'] ?? '') === 'revoked')) {
        return ['Revoked', 'status-overdue'];
    }
    if (!empty($code['used_at']) || (($code['status'] ?? '') === 'used')) {
        return ['Used', 'status-verified'];
    }
    if (!empty($code['expires_at']) && strtotime($code['expires_at']) <= time()) {
        return ['Expired', 'status-overdue'];
    }
    return ['Active', 'status-paid'];
};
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
                <div class="admin-form-row">
                    <div><label for="announcement-audience">Audience</label>
                        <select id="announcement-audience" name="announcement_audience" data-announcement-audience required>
                            <option value="all">All approved residents</option>
                            <option value="homeowners">Homeowners</option>
                            <option value="tenants">Tenants</option>
                            <option value="block" <?= $subdivisionBlocks === [] ? 'disabled' : '' ?>>Specific block</option>
                        </select>
                    </div>
                    <div><label for="announcement-action">Resident action</label>
                        <select id="announcement-action" name="announcement_action" data-announcement-action required>
                            <option value="none">No response required</option>
                            <option value="acknowledge">Acknowledge this notice</option>
                            <option value="rsvp">RSVP (going / not going)</option>
                        </select>
                    </div>
                </div>
                <div class="admin-form-row">
                    <div data-audience-block hidden>
                        <label for="announcement-block">Affected block</label>
                        <select id="announcement-block" name="announcement_block" disabled>
                            <option value="">Choose a block</option>
                            <?php foreach ($subdivisionBlocks as $blockNo): ?>
                                <option value="<?= (int) $blockNo ?>">Block <?= (int) $blockNo ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div><label for="announcement-due-date">Deadline or event date</label>
                        <input id="announcement-due-date" name="announcement_due_date" type="date" min="<?= e(date('Y-m-d')) ?>" data-announcement-deadline>
                        <small class="admin-field-help">Required for acknowledgment or RSVP. Residents who still need to respond get in-app reminders within 3 days of the deadline and on the deadline.</small>
                    </div>
                </div>
                <label for="announcement-linked-fee">Link a fee or payment</label>
                <select id="announcement-linked-fee" name="linked_fee_id">
                    <option value="">No linked fee</option>
                    <?php foreach ($announcementFeeOptions as $fee): ?>
                        <option value="<?= (int) $fee['id'] ?>"><?= e($fee['title']) ?> · ₱<?= number_format((float) $fee['amount'], 2) ?> · due <?= e(date('M j, Y', strtotime($fee['due_date']))) ?></option>
                    <?php endforeach; ?>
                </select>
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
                        <small>
                            Audience:
                            <?= e(match ($announcement['announcement_audience']) {
                                'homeowners' => 'Homeowners',
                                'tenants' => 'Tenants',
                                'block' => 'Block ' . (int) $announcement['announcement_block'],
                                default => 'All approved residents',
                            }) ?>
                            · <?= e(match ($announcement['announcement_action']) {
                                'acknowledge' => 'Acknowledgment required',
                                'rsvp' => 'RSVP required',
                                default => 'No response required',
                            }) ?>
                            <?= $announcement['announcement_due_date'] ? ' · ' . ($announcement['announcement_action'] === 'none' ? 'Date ' : 'Deadline ') . e(date('M j, Y', strtotime($announcement['announcement_due_date']))) : '' ?>
                        </small>
                    </div>
                    <p><?= nl2br(e($announcement['body'])) ?></p>
                    <?php if ($announcement['announcement_action'] === 'acknowledge'): ?>
                        <p class="announcement-response-summary"><?= (int) $announcement['acknowledged_count'] ?> of <?= (int) $announcement['audience_count'] ?> residents acknowledged</p>
                    <?php elseif ($announcement['announcement_action'] === 'rsvp'): ?>
                        <p class="announcement-response-summary"><?= (int) $announcement['attending_count'] ?> attending · <?= (int) $announcement['not_attending_count'] ?> not attending · <?= (int) $announcement['response_count'] ?> of <?= (int) $announcement['audience_count'] ?> responded</p>
                    <?php endif; ?>
                    <?php if ($announcement['linked_fee_title']): ?><p class="announcement-response-summary">Linked fee: <?= e($announcement['linked_fee_title']) ?></p><?php endif; ?>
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
                <div><strong><?= e($payment['title']) ?> · ₱<?= number_format((float) $payment['amount'], 2) ?></strong><small><?= e($payment['full_name']) ?> · <?= e($payment['house_no']) ?> · <?= e($payment['method']) ?><?= $payment['reference_no'] ? ' · Ref ' . e($payment['reference_no']) : '' ?><?= $payment['provider'] === 'demo' ? ' · DEMO ONLY — NO MONEY CHARGED' : '' ?></small>
                    <?php if ($payment['proof_image']): ?><a href="index.php?action=receipt&amp;id=<?= (int) $payment['id'] ?>" target="_blank" rel="noopener">View receipt</a><?php endif; ?></div>
                <form method="post" action="index.php?action=review-payment" class="review-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="payment_id" value="<?= (int) $payment['id'] ?>">
                    <input type="text" name="remarks" maxlength="2000" placeholder="Optional note">
                    <button class="button button-primary" name="status" value="verified" type="submit">Verify</button><button class="button button-logout" name="status" value="rejected" type="submit">Reject</button>
                </form>
            </div><?php endforeach; ?>
        </section>
        <section class="admin-card admin-list-card">
            <h2>Payment decision history <span><?= count($reviewedPayments) ?></span></h2>
            <p class="muted-copy">Latest 100 verified and rejected payments, including reviewer notes and proof.</p>
            <?php if ($reviewedPayments === []): ?><p class="muted-copy">No payment decisions have been recorded yet.</p><?php endif; ?>
            <?php foreach ($reviewedPayments as $payment): ?>
                <div class="admin-row payment-audit-row">
                    <div>
                        <strong><?= e($payment['title']) ?> · ₱<?= number_format((float) $payment['amount'], 2) ?></strong>
                        <small><?= e($payment['full_name']) ?> · <?= e($payment['house_no']) ?> · <?= e(ucfirst(str_replace('-', ' ', $payment['method']))) ?><?= $payment['reference_no'] ? ' · Ref ' . e($payment['reference_no']) : '' ?><?= $payment['provider'] === 'demo' ? ' · DEMO ONLY — NO MONEY CHARGED' : '' ?></small>
                        <small>Submitted <?= e(date('M j, Y · g:i a', strtotime($payment['created_at']))) ?> · <?= e($payment['status'] === 'verified' ? 'Verified' : 'Rejected') ?> <?= e(date('M j, Y · g:i a', strtotime($payment['verified_at']))) ?> by <?= e($payment['reviewer_name'] ?: 'Former administrator') ?></small>
                        <?php if ($payment['remarks']): ?><small>Review note: <?= e($payment['remarks']) ?></small><?php endif; ?>
                        <?php if ($payment['proof_image']): ?><a href="index.php?action=receipt&amp;id=<?= (int) $payment['id'] ?>" target="_blank" rel="noopener">View uploaded receipt / proof</a><?php endif; ?>
                    </div>
                    <span class="bill-status <?= $payment['status'] === 'verified' ? 'status-paid' : 'status-overdue' ?>"><?= e(ucfirst($payment['status'])) ?></span>
                </div>
            <?php endforeach; ?>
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
                <label class="checkbox-label"><input type="checkbox" name="share_receipt" value="1"> Share this receipt with approved residents</label>
                <p class="muted-copy">Only share receipts after checking that they do not contain personal or payment-account details.</p>
                <button class="button button-primary" type="submit">Record expense</button>
            </form>
        </section>
        <section class="admin-card admin-list-card">
            <h2>Expense history</h2>
            <?php if ($expenses === []): ?><p class="muted-copy">No expenses recorded.</p><?php endif; ?>
            <?php foreach ($expenses as $expense): ?><div class="history-row expense-history-row"><span><strong><?= e($expense['description']) ?></strong><small><?= e($expense['category']) ?> · <?= e(date('M j, Y', strtotime($expense['expense_date']))) ?> · <?= e($expense['full_name']) ?></small><?php if ($expense['receipt_image']): ?><small><?= $expense['receipt_shared_with_residents'] ? 'Receipt shared with residents' : 'Receipt admin-only' ?></small><?php endif; ?></span><strong>₱<?= number_format((float) $expense['amount'], 2) ?></strong><?php if ($expense['receipt_image']): ?><span class="expense-row-actions"><a href="index.php?action=expense-receipt&amp;id=<?= (int) $expense['id'] ?>" target="_blank" rel="noopener">View receipt</a><form method="post" action="index.php?action=set-expense-receipt-sharing"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="expense_id" value="<?= (int) $expense['id'] ?>"><input type="hidden" name="share_receipt" value="<?= $expense['receipt_shared_with_residents'] ? '0' : '1' ?>"><button class="button button-outline" type="submit"><?= $expense['receipt_shared_with_residents'] ? 'Stop sharing' : 'Share with residents' ?></button></form></span><?php endif; ?></div><?php endforeach; ?>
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

    <section class="admin-card admin-registration-codes">
        <h2>Lot registration codes</h2>
        <p class="muted-copy">Issue a one-time code for a specific Block and Lot. It expires in 24 hours; the registrant still needs the required account approval.</p>
        <form class="admin-form" method="post" action="index.php?action=create-registration-code">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <label for="registration-code-lot">Block and Lot</label>
            <select id="registration-code-lot" name="lot_id" required>
                <option value="">Select a lot</option>
                <?php foreach ($subdivisionLots as $lot): ?>
                    <option value="<?= e($lot['svg_id']) ?>">Block <?= (int) $lot['block_no'] ?>, Lot <?= (int) $lot['lot_no'] ?></option>
                <?php endforeach; ?>
            </select>
            <button class="button button-primary" type="submit">Generate registration code</button>
        </form>
        <div class="registration-code-history">
            <h3>Recent codes</h3>
            <?php if ($registrationCodes === []): ?>
                <p class="muted-copy">No registration codes have been issued.</p>
            <?php else: ?>
                <?php foreach ($registrationCodes as $code): ?>
                    <?php [$codeStatus, $codeStatusClass] = $registrationCodeStatus($code); ?>
                    <div class="admin-row">
                        <div><strong>Block <?= (int) $code['block_no'] ?>, Lot <?= (int) $code['lot_no'] ?></strong><small>Issued by <?= e($code['issuer_name']) ?> · <?= e(date('M j, Y g:i a', strtotime($code['created_at']))) ?> · Expires <?= e(date('M j, Y g:i a', strtotime($code['expires_at']))) ?></small></div>
                        <span class="post-tag <?= e($codeStatusClass) ?>"><?= e($codeStatus) ?></span>
                        <?php if ($codeStatus === 'Active'): ?>
                            <form method="post" action="index.php?action=revoke-registration-code">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="code_id" value="<?= (int) $code['id'] ?>">
                                <button class="button button-logout" type="submit">Revoke</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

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
    <?php elseif ($adminSection === 'community-requests'): ?>

    <section class="admin-card admin-request-queue">
        <h2>Community requests <span><?= count($communityRequests) ?></span></h2>
        <p class="muted-copy">Assign an administrator, set a target date, and keep residents informed through resolution.</p>
        <?php if ($communityRequests === []): ?>
            <p class="muted-copy">There are no community requests to track.</p>
        <?php endif; ?>
        <?php foreach ($communityRequests as $request): ?>
            <details class="admin-request-card">
                <summary class="admin-request-summary">
                    <h3><?= e($request['title']) ?></h3>
                    <p class="admin-request-body"><?= nl2br(e($request['body'])) ?></p>
                    <span class="admin-request-disclosure">View details</span>
                </summary>
                <div class="admin-request-details">
                    <div class="admin-request-heading">
                        <div>
                            <span class="eyebrow"><?= e(ucfirst($request['category'])) ?> · <?= e($request['house_no'] ?: 'Community') ?></span>
                        </div>
                        <span class="post-tag <?= $request['status'] === 'resolved' ? 'tag-resolved' : ($request['status'] === 'in_progress' ? 'tag-progress' : 'tag-open') ?>"><?= e(str_replace('_', ' ', ucfirst($request['status']))) ?></span>
                    </div>
                    <div class="admin-request-meta">
                        <span><?= e($request['full_name']) ?> · <?= e(date('M j, Y', strtotime($request['created_at']))) ?></span>
                        <a href="index.php?page=home&amp;post=<?= (int) $request['id'] ?>#post-<?= (int) $request['id'] ?>">Open discussion · <?= (int) $request['comment_count'] ?> comments</a>
                        <?php if (!empty($request['post_image'])): ?>
                            <a href="index.php?action=post-image&amp;id=<?= (int) $request['id'] ?>" target="_blank" rel="noopener">View attached photo</a>
                        <?php endif; ?>
                    </div>
                    <form method="post" action="index.php?action=update-community-request" class="admin-request-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="post_id" value="<?= (int) $request['id'] ?>">
                        <div>
                            <label for="request-status-<?= (int) $request['id'] ?>">Status</label>
                            <select id="request-status-<?= (int) $request['id'] ?>" name="status">
                                <option value="open" <?= $request['status'] === 'open' ? 'selected' : '' ?>>Open</option>
                                <option value="in_progress" <?= $request['status'] === 'in_progress' ? 'selected' : '' ?>>In progress</option>
                                <option value="resolved" <?= $request['status'] === 'resolved' ? 'selected' : '' ?>>Resolved</option>
                            </select>
                        </div>
                        <div>
                            <label for="request-assignee-<?= (int) $request['id'] ?>">Assigned administrator</label>
                            <select id="request-assignee-<?= (int) $request['id'] ?>" name="assigned_admin_id">
                                <option value="">Unassigned</option>
                                <?php foreach ($adminAssignees as $assignee): ?>
                                    <option value="<?= (int) $assignee['id'] ?>" <?= (int) $request['assigned_admin_id'] === (int) $assignee['id'] ? 'selected' : '' ?>><?= e($assignee['full_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="request-due-date-<?= (int) $request['id'] ?>">Target date</label>
                            <input id="request-due-date-<?= (int) $request['id'] ?>" type="date" name="due_date" value="<?= e($request['due_date'] ?? '') ?>">
                        </div>
                        <div class="admin-request-note-field">
                            <label for="request-note-<?= (int) $request['id'] ?>">Resident update (optional)</label>
                            <textarea id="request-note-<?= (int) $request['id'] ?>" name="note" rows="2" maxlength="2000" placeholder="Share an update with the resident"></textarea>
                        </div>
                        <button class="button button-primary" type="submit">Save request update</button>
                    </form>
                </div>
            </details>
        <?php endforeach; ?>
    </section>
    <?php elseif ($page === 'admin' && $adminSection === 'overview'): ?>

    <div class="admin-report-heading">
        <div><h2>Community reports</h2><p>Key resident, finance, property, and community activity indicators.</p></div>
        <span class="admin-report-period">Current status · Month to date <?= e(date('F Y')) ?></span>
    </div>
    <div class="admin-report-tabs" role="tablist" aria-label="Report categories" data-admin-report-tabs>
        <button class="admin-report-tab" type="button" id="admin-report-tab-residents" role="tab" aria-selected="true" aria-controls="admin-report-panel-residents" tabindex="0" data-report-tab="residents">Residents</button>
        <button class="admin-report-tab" type="button" id="admin-report-tab-finance" role="tab" aria-selected="false" aria-controls="admin-report-panel-finance" tabindex="-1" data-report-tab="finance">Finance</button>
        <button class="admin-report-tab" type="button" id="admin-report-tab-dues" role="tab" aria-selected="false" aria-controls="admin-report-panel-dues" tabindex="-1" data-report-tab="dues">Dues</button>
        <button class="admin-report-tab" type="button" id="admin-report-tab-community" role="tab" aria-selected="false" aria-controls="admin-report-panel-community" tabindex="-1" data-report-tab="community">Community</button>
        <button class="admin-report-tab" type="button" id="admin-report-tab-subdivision" role="tab" aria-selected="false" aria-controls="admin-report-panel-subdivision" tabindex="-1" data-report-tab="subdivision">Subdivision</button>
    </div>
    <div class="admin-report-panels">
        <section class="admin-card admin-report-panel" id="admin-report-panel-residents" role="tabpanel" aria-labelledby="admin-report-tab-residents" tabindex="0" data-report-panel="residents">
            <div class="admin-report-row"><span>Approved accounts</span><strong><?= (int) $adminReport['approved_residents'] ?></strong></div>
            <div class="admin-report-row"><span>Homeowners / tenants</span><strong><?= (int) $adminReport['approved_homeowners'] ?> / <?= (int) $adminReport['approved_tenants'] ?></strong></div>
            <div class="admin-report-row"><span>Awaiting approval</span><strong><?= (int) $adminReport['pending_residents'] ?></strong></div>
            <div class="admin-report-row"><span>Rejected accounts</span><strong><?= (int) $adminReport['rejected_residents'] ?></strong></div>
            <div class="admin-report-row"><span>Registered this month</span><strong><?= (int) $adminReport['new_residents_this_month'] ?></strong></div>
            <a class="admin-report-link" href="index.php?page=admin&amp;section=resident-requests">Review resident requests</a>
        </section>

        <section class="admin-card admin-report-panel" id="admin-report-panel-finance" role="tabpanel" aria-labelledby="admin-report-tab-finance" tabindex="0" data-report-panel="finance" hidden>
            <div class="admin-report-row"><span>Verified collections this month</span><strong>₱<?= number_format((float) $adminReport['collections_this_month'], 2) ?></strong></div>
            <div class="admin-report-row"><span>Payments verified this month</span><strong><?= (int) $adminReport['verified_payments_this_month'] ?></strong></div>
            <div class="admin-report-row"><span>Verified collections all time</span><strong>₱<?= number_format((float) $adminReport['collections_all_time'], 2) ?></strong></div>
            <div class="admin-report-row"><span>Payments to review</span><strong><?= (int) $adminReport['payments_awaiting_review'] ?> · ₱<?= number_format((float) $adminReport['pending_payment_amount'], 2) ?></strong></div>
            <div class="admin-report-row"><span>Rejected payments (all time)</span><strong><?= (int) $adminReport['rejected_payments'] ?> · ₱<?= number_format((float) $adminReport['rejected_payment_amount'], 2) ?></strong></div>
            <div class="admin-report-row"><span>Expenses month to date</span><strong>₱<?= number_format((float) $adminReport['expenses_this_month'], 2) ?></strong></div>
            <div class="admin-report-subheading">Expenses by category · month to date</div>
            <?php if ($communityExpenseCategories === []): ?><p class="admin-report-note">No expenses recorded this month.</p><?php endif; ?>
            <?php foreach ($communityExpenseCategories as $expenseCategory): ?>
                <div class="admin-report-row"><span><?= e($expenseCategory['category']) ?> · <?= (int) $expenseCategory['expense_count'] ?> items</span><strong>₱<?= number_format((float) $expenseCategory['total_amount'], 2) ?></strong></div>
            <?php endforeach; ?>
            <div class="admin-report-row"><span>All-time expenses</span><strong>₱<?= number_format((float) $adminReport['expenses_all_time'], 2) ?></strong></div>
            <div class="admin-report-row"><span>Net this month</span><strong>₱<?= number_format((float) $adminReport['collections_this_month'] - (float) $adminReport['expenses_this_month'], 2) ?></strong></div>
            <a class="admin-report-link" href="index.php?page=admin&amp;section=fees-payments">Review fees and payments</a>
            <a class="admin-report-link" href="index.php?page=admin&amp;section=expenses">Review expenses and receipts</a>
        </section>

        <section class="admin-card admin-report-panel" id="admin-report-panel-dues" role="tabpanel" aria-labelledby="admin-report-tab-dues" tabindex="0" data-report-panel="dues" hidden>
            <div class="admin-report-row"><span>Monthly fee items due</span><strong><?= (int) $adminReport['monthly_fees_due'] ?></strong></div>
            <div class="admin-report-row"><span>All fees scheduled this month</span><strong>₱<?= number_format((float) $adminReport['fees_scheduled_this_month'], 2) ?></strong></div>
            <div class="admin-report-row"><span>Overdue resident fee items</span><strong><?= (int) $adminReport['overdue_fee_obligations'] ?></strong></div>
            <div class="admin-report-row"><span>Overdue unpaid balance</span><strong>₱<?= number_format((float) $adminReport['overdue_fee_amount'], 2) ?></strong></div>
            <p class="admin-report-note">Overdue balances include approved resident accounts with a fee past its due date and no verified latest payment.</p>
        </section>

        <section class="admin-card admin-report-panel" id="admin-report-panel-community" role="tabpanel" aria-labelledby="admin-report-tab-community" tabindex="0" data-report-panel="community" hidden>
            <div class="admin-report-row"><span>Active announcements</span><strong><?= (int) $adminReport['active_announcements'] ?></strong></div>
            <div class="admin-report-row"><span>Open posts</span><strong><?= (int) $adminReport['open_community_posts'] ?></strong></div>
            <div class="admin-report-row"><span>In progress</span><strong><?= (int) $adminReport['in_progress_community_posts'] ?></strong></div>
            <div class="admin-report-row"><span>Resolved posts</span><strong><?= (int) $adminReport['resolved_community_posts'] ?></strong></div>
            <div class="admin-report-row"><span>Posts this month</span><strong><?= (int) $adminReport['posts_this_month'] ?></strong></div>
            <div class="admin-report-row"><span>Comments / reactions this month</span><strong><?= (int) $adminReport['comments_this_month'] ?> / <?= (int) $adminReport['reactions_this_month'] ?></strong></div>
            <a class="admin-report-link" href="index.php?page=admin&amp;section=community-requests">Open request tracking</a>
        </section>

        <section class="admin-card admin-report-panel" id="admin-report-panel-subdivision" role="tabpanel" aria-labelledby="admin-report-tab-subdivision" tabindex="0" data-report-panel="subdivision" hidden>
            <div class="admin-report-row"><span>Total mapped lots</span><strong><?= (int) $adminReport['total_lots'] ?></strong></div>
            <div class="admin-report-row"><span>Lots linked to approved residents</span><strong><?= (int) $adminReport['linked_occupied_lots'] ?></strong></div>
            <div class="admin-report-row"><span>Lots without an approved linked account</span><strong><?= max(0, (int) $adminReport['total_lots'] - (int) $adminReport['linked_occupied_lots']) ?></strong></div>
            <a class="admin-report-link" href="index.php?page=admin&amp;section=subdivision-map">Open subdivision map</a>
        </section>
    </div>
    <?php endif; ?>
</section>
