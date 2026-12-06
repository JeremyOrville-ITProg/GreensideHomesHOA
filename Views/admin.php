<?php
if (!isset($user) || $user['role'] !== 'admin') {
    return;
}
$pendingResidents ??= [];
$pendingPayments ??= [];
$expenses ??= [];
$approvedResidents ??= 0;
?>
<section class="page-view <?= $page === 'admin' ? '' : 'hidden' ?>" id="page-admin" aria-labelledby="admin-title" aria-hidden="<?= $page !== 'admin' ? 'true' : 'false' ?>">
    <div class="page-heading"><div><h1 id="admin-title">HOA management</h1></div></div>

    <div class="admin-grid">
        <details class="admin-card admin-collapsible">
            <summary><span class="admin-collapsible-title">Post an announcement</span><span class="admin-collapse-icon" aria-hidden="true"></span></summary>
            <form method="post" action="index.php?action=create-announcement" class="admin-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <label for="announcement-title">Announcement title</label><input id="announcement-title" name="title" maxlength="200" required>
                <label for="announcement-body">Message</label><textarea id="announcement-body" name="body" rows="3" maxlength="10000" required></textarea>
                <label class="admin-checkbox" for="announcement-pinned"><input id="announcement-pinned" name="is_pinned" type="checkbox" value="1"> Pin this announcement</label>
                <button class="button button-primary" type="submit">Publish announcement</button>
            </form>
        </details>
        <details class="admin-card admin-collapsible">
            <summary><span class="admin-collapsible-title">Create a fee</span><span class="admin-collapse-icon" aria-hidden="true"></span></summary>
            <form method="post" action="index.php?action=create-fee" class="admin-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <label for="fee-title">Fee title</label><input id="fee-title" name="title" maxlength="150" required>
                <label for="fee-description">Description</label><textarea id="fee-description" name="description" rows="2"></textarea>
                <div class="admin-form-row"><div><label for="fee-amount">Amount (PHP)</label><input id="fee-amount" name="amount" type="number" min="0.01" step="0.01" required></div>
                    <div><label for="fee-type">Type</label><select id="fee-type" name="type"><option value="monthly">Monthly</option><option value="special">Special</option></select></div></div>
                <label for="fee-due-date">Due date</label><input id="fee-due-date" name="due_date" type="date" required>
                <button class="button button-primary" type="submit">Create fee</button>
            </form>
        </details>
        <details class="admin-card admin-collapsible">
            <summary><span class="admin-collapsible-title">Record an expense</span><span class="admin-collapse-icon" aria-hidden="true"></span></summary>
            <form method="post" action="index.php?action=create-expense" class="admin-form" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <label for="expense-description">Description</label><input id="expense-description" name="description" maxlength="10000" required>
                <div class="admin-form-row"><div><label for="expense-amount">Amount (PHP)</label><input id="expense-amount" name="amount" type="number" min="0.01" step="0.01" required></div>
                    <div><label for="expense-category">Category</label><input id="expense-category" name="category" maxlength="100" required></div></div>
                <label for="expense-date">Expense date</label><input id="expense-date" name="expense_date" type="date" required>
                <label for="expense-receipt">Receipt (optional)</label><input id="expense-receipt" name="receipt_image" type="file" accept="image/jpeg,image/png,image/webp,application/pdf">
                <button class="button button-primary" type="submit">Record expense</button>
            </form>
        </details>
    </div>

    <section class="admin-card subdivision-card">
        <div class="subdivision-card-header">
            <div><span class="eyebrow">SITE MAP</span><h2>Greenside subdivision plan</h2></div>
            <div class="map-controls" aria-label="Map controls">
                <button type="button" id="map-zoom-out" aria-label="Zoom out">−</button>
                <button type="button" id="map-zoom-reset">Reset</button>
                <button type="button" id="map-zoom-in" aria-label="Zoom in">＋</button>
            </div>
        </div>
        <div class="subdivision-map" id="subdivision-map">
            <div class="subdivision-map-canvas" id="subdivision-map-canvas" aria-label="Interactive subdivision map">
                <div class="map-loading">Loading subdivision plan…</div>
            </div>
            <div class="map-selection" id="map-selection" aria-live="polite">Click a map position to inspect it.</div>
        </div>
    </section>

    <?php if ($pendingResidents !== []): ?>
        <section class="admin-card admin-list-card"><h2>Resident requests <span><?= count($pendingResidents) ?></span></h2>
            <?php foreach ($pendingResidents as $resident): ?><div class="admin-row">
                <div><strong><?= e($resident['full_name']) ?></strong><small><?= e($resident['email']) ?> · <?= e($resident['house_no']) ?> · <?= e(ucfirst($resident['occupancy_type'])) ?></small>
                    <?php if ($resident['ownership_proof']): ?><a href="index.php?action=ownership-proof&amp;id=<?= (int) $resident['id'] ?>" target="_blank" rel="noopener">View ownership proof</a><?php endif; ?>
                </div>
                <form method="post" action="index.php?action=approve-resident"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="user_id" value="<?= (int) $resident['id'] ?>"><input type="hidden" name="status" value="approved"><button class="button button-primary" type="submit">Approve</button></form>
                <form method="post" action="index.php?action=approve-resident"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="user_id" value="<?= (int) $resident['id'] ?>"><input type="hidden" name="status" value="rejected"><button class="button button-logout" type="submit">Reject</button></form>
            </div><?php endforeach; ?>
        </section>
    <?php endif; ?>

    <section class="admin-card admin-list-card"><h2>Payments awaiting review <span><?= count($pendingPayments) ?></span></h2>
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

    <section class="admin-card admin-list-card"><h2>Recent expenses</h2>
        <?php if ($expenses === []): ?><p class="muted-copy">No expenses recorded.</p><?php endif; ?>
        <?php foreach ($expenses as $expense): ?><div class="history-row"><span><strong><?= e($expense['description']) ?></strong><small><?= e($expense['category']) ?> · <?= e(date('M j, Y', strtotime($expense['expense_date']))) ?> · <?= e($expense['full_name']) ?></small></span><strong>₱<?= number_format((float) $expense['amount'], 2) ?></strong></div><?php endforeach; ?>
    </section>

    <div class="admin-card admin-analytics">
        <div class="admin-analytics-grid">
            <div class="admin-analytics-item"><span class="analytics-card-heading">Approved Residents</span><span class="analytics-card-data">Currently Approved Accounts: <?= (int) $approvedResidents ?></span><span class="analytics-card-data">Awaiting Approval: <?= count($pendingResidents) ?></span></div>
            <div class="admin-analytics-item"><span class="analytics-card-heading">Monthly Fees</span><span class="analytics-card-data">Expected Amount:</span><span class="analytics-card-data">Current Total:</span></div>
            <div class="admin-analytics-item"><span class="analytics-card-heading">Monthly Community Activity</span><span class="analytics-card-data">Announcements:</span><span class="analytics-card-data">Concerns:</span><span class="analytics-card-data">Suggestions:</span></div>
            <div class="admin-analytics-item"></div>
        </div>
    </div>
</section>
