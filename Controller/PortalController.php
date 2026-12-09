<?php
declare(strict_types=1);

final class PortalController
{
    private UserRepository $users;
    private PortalRepository $portal;
    private AuthController $auth;

    public function __construct(private readonly PDO $db)
    {
        $this->users = new UserRepository($db);
        $this->portal = new PortalRepository($db);
        $this->auth = new AuthController($db, $this->users);
    }

    public function dispatch(): void
    {
        $action = (string) ($_GET['action'] ?? 'dashboard');
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($action === 'login' && $method === 'POST') {
            $this->auth->login();
        }
        if ($action === 'register' && $method === 'POST') {
            $this->auth->register();
        }
        if ($action === 'logout' && $method === 'POST') {
            $this->auth->logout();
        }
        if ($action === 'login' || $action === 'register') {
            $this->showAuthPage($action);
            return;
        }
        if ($action === 'paymongo-webhook' && $method === 'POST') {
            $this->handlePayMongoWebhook();
            return;
        }
        if ($action === 'paymongo-success') {
            flash('success', 'PayMongo test checkout completed. Your payment will update when the webhook is received.');
            redirect_to('index.php?page=bills');
        }
        if ($action === 'paymongo-cancel') {
            flash('error', 'PayMongo test checkout was cancelled. No amount was charged.');
            redirect_to('index.php?page=bills');
        }

        if (!current_user()) {
            redirect_to('index.php?action=login');
        }

        if ($action === 'subdivision-lot' && $method === 'GET') {
            $this->requireRole(['admin']);
            $this->showSubdivisionLot();
            return;
        }

        // Community comments: route comment submissions to the JSON endpoint.
        if ($action === 'comment' && $method === 'POST') {
            $this->addComment();
            return;
        }
        if ($action === 'reaction' && $method === 'POST') {
            $this->toggleReaction();
            return;
        }
        if ($action === 'notification-read' && $method === 'POST') {
            $this->markNotificationsRead();
            return;
        }
        if ($action === 'receipt' && $method === 'GET') {
            $this->showReceipt();
            return;
        }
        if ($action === 'expense-receipt' && $method === 'GET') {
            $this->showExpenseReceipt();
            return;
        }
        if ($action === 'post-image' && $method === 'GET') {
            $this->showPostImage();
            return;
        }
        if ($action === 'ownership-proof' && $method === 'GET') {
            $this->showOwnershipProof();
            return;
        }
        if ($method === 'POST') {
            $this->handlePortalPost($action);
            return;
        }

        $this->showDashboard();
    }

    private function showAuthPage(string $page): void
    {
        if (current_user()) {
            redirect_to('index.php');
        }

        $reservedHomeownerAddresses = $page === 'register'
            ? $this->users->reservedHomeownerAddresses()
            : [];
        $flashMessage = consume_flash();
        require __DIR__ . '/../Views/auth.php';
    }

    private function showSubdivisionLot(): void
    {
        $lotId = (string) ($_GET['lot'] ?? '');
        if (!preg_match('/^B[1-9]\d*-L[1-9]\d*$/D', $lotId)) {
            $this->showSubdivisionLotNotFound();
            return;
        }

        $lot = (new SubdivisionRepository($this->db))->lotDetails($lotId);
        if ($lot === null) {
            $this->showSubdivisionLotNotFound();
            return;
        }

        require __DIR__ . '/../Views/subdivision_lot.php';
    }

    private function showSubdivisionLotNotFound(): void
    {
        http_response_code(404);
        $errorMessage = 'That subdivision lot could not be found.';
        require __DIR__ . '/../Views/error.php';
    }

    private function showDashboard(): void
    {
        $user = current_user();
        $freshUser = $this->users->findById((int) $user['id']);
        if ($freshUser === null || $freshUser['status'] !== 'approved') {
            $_SESSION = [];
            session_regenerate_id(true);
            flash('error', 'Your account is no longer active. Contact your HOA administrator.');
            redirect_to('index.php?action=login');
        }
        $_SESSION['user']['full_name'] = $freshUser['full_name'];
        $_SESSION['user']['email'] = $freshUser['email'];
        $_SESSION['user']['house_no'] = $freshUser['house_no'];
        $_SESSION['user']['subdivision_lot_id'] = $freshUser['subdivision_lot_id'];
        $_SESSION['user']['role'] = $freshUser['role'];
        $_SESSION['user']['occupancy_type'] = $freshUser['occupancy_type'];
        $user = $_SESSION['user'];

        if ($user['role'] === 'admin' && !$this->cleanupReviewedOwnershipProofs()) {
            flash(
                'error',
                'A reviewed ownership proof could not be deleted yet. Cleanup will retry on your next visit.'
            );
        }

        $page = (string) ($_GET['page'] ?? 'home');
        $allowedPages = ['home', 'bills', 'alerts', 'profile', 'create', 'admin'];
        if (!in_array($page, $allowedPages, true)
            || ($page === 'admin' && !$this->canAccessAdmin($user))) {
            $page = 'home';
        }
        $adminSection = 'overview';
        if ($page === 'admin') {
            $adminSection = (string) ($_GET['section'] ?? 'overview');
            $allowedAdminSections = [
                'announcements',
                'fees-payments',
                'expenses',
                'subdivision-map',
                'resident-requests',
                'community-requests',
                'overview',
            ];
            if (!in_array($adminSection, $allowedAdminSections, true)) {
                flash('error', 'That HOA management section is unavailable.');
                redirect_to('index.php?page=admin&section=overview');
            }
        }

        $requestedPostId = filter_var($_GET['post'] ?? null, FILTER_VALIDATE_INT);
        $posts = $this->portal->posts(
            (int) $user['id'],
            $user['role'] === 'admin',
            is_int($requestedPostId) && $requestedPostId > 0 ? $requestedPostId : null
        );
        $postIds = array_map(static fn(array $post): int => (int) $post['id'], $posts);
        $announcementResponses = $user['role'] === 'resident'
            ? $this->portal->announcementResponses((int) $user['id'], $postIds)
            : [];
        if ($user['role'] === 'resident') {
            $this->portal->deliverAnnouncementReminders((int) $user['id']);
        }
        // Community comments: load the comment threads for the visible posts.
        $commentsByPost = $this->portal->commentsForPosts($postIds);
        $reactedPostIds = $this->portal->reactedPostIds((int) $user['id'], $postIds);
        $userReactions = $this->portal->userReactions((int) $user['id'], $postIds);
        $fees = $this->portal->feesForResident((int) $user['id']);
        $transactionHistory = $this->portal->feeTransactionHistory((int) $user['id']);
        $notifications = $this->portal->notifications((int) $user['id']);
        $unreadCount = count(array_filter(
            $notifications,
            static fn(array $notification): bool => !(bool) $notification['is_read']
        ));


        /*Retrieving data from database for Analytics */
        $pendingResidents = $this->canManageResidents($user) ? $this->users->pendingResidents() : [];
        $pendingTenants = $this->canManageTenants($user)
            ? $this->users->pendingTenantsForHomeowner((int) $user['id'])
            : [];
        $registrationCodes = [];
        if ($user['role'] === 'admin' && $page === 'admin' && $adminSection === 'resident-requests') {
            $registrationCodes = $this->users->registrationCodesForAdmin();
        } elseif ($user['role'] === 'resident' && $user['occupancy_type'] === 'homeowner') {
            $registrationCodes = $this->users->registrationCodesForHomeowner((int) $user['id']);
        }
        $subdivisionLots = $user['role'] === 'admin'
            ? (new SubdivisionRepository($this->db))->lots()
            : [];
        
        $pendingPayments = $this->canReviewPayments($user) ? $this->portal->pendingPayments() : [];
        $reviewedPayments = $page === 'admin' && $adminSection === 'fees-payments'
            && $user['role'] === 'admin'
            ? $this->portal->reviewedPayments()
            : [];
        $expenses = $this->canManageExpenses($user) ? $this->portal->expenses() : [];
        $announcements = $adminSection === 'announcements' && $user['role'] === 'admin'
            ? $this->portal->announcements()
            : [];
        $announcementFeeOptions = $page === 'admin' && $adminSection === 'announcements'
            && $user['role'] === 'admin'
            ? $this->portal->announcementFeeOptions()
            : [];
        $communityRequests = $page === 'admin' && $adminSection === 'community-requests'
            && $user['role'] === 'admin'
            ? $this->portal->communityRequests()
            : [];
        $adminAssignees = $page === 'admin' && $adminSection === 'community-requests'
            && $user['role'] === 'admin'
            ? $this->portal->adminUsers()
            : [];
        $activityPostIds = array_values(array_unique(array_merge(
            $postIds,
            array_map(
                static fn(array $request): int => (int) $request['id'],
                $communityRequests
            )
        )));
        $postActivityByPost = $this->portal->postActivityForPosts($activityPostIds);
        $adminReport = $page === 'admin' && $adminSection === 'overview' && $user['role'] === 'admin'
            ? $this->portal->adminOverviewReport()
            : [];
        $communityFinancialSummary = [];
        $communityExpenseCategories = [];
        $communityRecentExpenses = [];
        if ($user['role'] === 'resident' && $page === 'bills') {
            $communityFinancialSummary = $this->portal->communityFinancialSummary();
            $communityExpenseCategories = $this->portal->communityExpenseCategories();
            $communityRecentExpenses = $this->portal->communityRecentExpenses();
        } elseif ($page === 'admin' && $adminSection === 'overview' && $user['role'] === 'admin') {
            $communityExpenseCategories = $this->portal->communityExpenseCategories();
        }
        $flashMessage = consume_flash();

        require __DIR__ . '/../Views/dashboard.php';
    }

    private function handlePortalPost(string $action): never
    {
        verify_csrf();
        $user = current_user();
        $userId = (int) $user['id'];

        switch ($action) {
            case 'create-post':
                $title = trim((string) ($_POST['title'] ?? ''));
                $body = trim((string) ($_POST['body'] ?? ''));
                $category = (string) ($_POST['category'] ?? '');
                if ($title === '' || mb_strlen($title) > 200 || $body === ''
                    || mb_strlen($body) > 10000
                    || !in_array($category, ['concern', 'question', 'suggestion'], true)) {
                    flash('error', 'Enter a post title and message and choose a valid category.');
                    redirect_to('index.php?page=create');
                }
                try {
                    $imagePath = store_private_upload(
                        $_FILES['post_image'] ?? [],
                        'posts',
                        false,
                        true
                    );
                } catch (DomainException $exception) {
                    flash('error', $exception->getMessage());
                    redirect_to('index.php?page=create');
                }
                try {
                    $this->portal->createPost($userId, $title, $body, $category, $imagePath);
                } catch (Throwable $exception) {
                    if ($imagePath !== null) {
                        $uploadedFile = __DIR__ . '/../storage/' . $imagePath;
                        if (is_file($uploadedFile) && !unlink($uploadedFile)) {
                            error_log('Community post image cleanup failed after post creation error.');
                        }
                    }
                    throw $exception;
                }
                flash('success', 'Your post was shared with the community.');
                redirect_to('index.php?page=home');

            // Validate post changes and let only the author or an admin update it.
            case 'edit-post':
                $postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
                $title = trim((string) ($_POST['title'] ?? ''));
                $body = trim((string) ($_POST['body'] ?? ''));
                $category = (string) ($_POST['category'] ?? '');
                if (!$postId || $title === '' || mb_strlen($title) > 200
                    || $body === '' || mb_strlen($body) > 10000
                    || !in_array($category, ['concern', 'question', 'suggestion'], true)) {
                    flash('error', 'Enter a post title and message and choose a valid category.');
                    redirect_to('index.php?page=home');
                }
                if (!$this->portal->updatePost(
                    $postId,
                    $userId,
                    $user['role'] === 'admin',
                    $title,
                    $body,
                    $category
                )) {
                    flash('error', 'That post is unavailable or you do not have permission to edit it.');
                    redirect_to('index.php?page=home');
                }
                flash('success', 'Your post was updated.');
                redirect_to('index.php?page=home');

            // Archive without deleting, restricted to the author or an admin.
            case 'archive-post':
                $postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
                if (!$postId) {
                    flash('error', 'Choose a valid post to archive.');
                    redirect_to('index.php?page=home');
                }
                if (!$this->portal->archivePost($postId, $userId, $user['role'] === 'admin')) {
                    flash('error', 'That post is unavailable or you do not have permission to archive it.');
                    redirect_to('index.php?page=home');
                }
                flash('success', 'The post was archived, not deleted.');
                redirect_to('index.php?page=home');

            case 'update-community-request':
                $this->requireRole(['admin']);
                $postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
                $statusInput = $_POST['status'] ?? null;
                $assigneeValue = $_POST['assigned_admin_id'] ?? null;
                $dueDateValue = $_POST['due_date'] ?? null;
                $noteValue = $_POST['note'] ?? null;
                if (!is_string($statusInput) || !is_string($assigneeValue)
                    || !is_string($dueDateValue) || !is_string($noteValue)) {
                    flash('error', 'Enter a valid request status, administrator, due date, and update note.');
                    redirect_to('index.php?page=admin&section=community-requests');
                }
                $status = $statusInput;
                $assigneeInput = trim($assigneeValue);
                $assignedAdminId = $assigneeInput === ''
                    ? null
                    : filter_var($assigneeInput, FILTER_VALIDATE_INT);
                $dueDateInput = trim($dueDateValue);
                $dueDate = $dueDateInput !== '' ? $dueDateInput : null;
                $note = trim($noteValue);
                if (!$postId || !in_array($status, ['open', 'in_progress', 'resolved'], true)
                    || ($assigneeInput !== '' && (!$assignedAdminId || !is_int($assignedAdminId)))
                    || ($dueDate !== null && !$this->validDate($dueDate))
                    || mb_strlen($note) > 2000) {
                    flash('error', 'Enter a valid request status, administrator, due date, and update note.');
                    redirect_to('index.php?page=admin&section=community-requests');
                }
                try {
                    $updated = $this->portal->updateCommunityRequest(
                        (int) $postId,
                        $userId,
                        $status,
                        $assignedAdminId,
                        $dueDate,
                        $note
                    );
                } catch (DomainException $exception) {
                    flash('error', $exception->getMessage());
                    redirect_to('index.php?page=admin&section=community-requests');
                }
                if (!$updated) {
                    flash('error', 'That request is unavailable.');
                    redirect_to('index.php?page=admin&section=community-requests');
                }
                flash('success', 'The community request was updated.');
                redirect_to('index.php?page=admin&section=community-requests');

            case 'create-announcement':
                $this->requireRole(['admin']);
                $title = trim((string) ($_POST['title'] ?? ''));
                $body = trim((string) ($_POST['body'] ?? ''));
                $dueDateInput = trim((string) ($_POST['announcement_due_date'] ?? ''));
                $dueDate = $dueDateInput !== '' ? $dueDateInput : null;
                $audience = (string) ($_POST['announcement_audience'] ?? '');
                $audienceBlockInput = trim((string) ($_POST['announcement_block'] ?? ''));
                $audienceBlock = $audienceBlockInput === ''
                    ? null
                    : filter_var($audienceBlockInput, FILTER_VALIDATE_INT);
                $announcementAction = (string) ($_POST['announcement_action'] ?? '');
                $linkedFeeInput = trim((string) ($_POST['linked_fee_id'] ?? ''));
                $linkedFeeId = $linkedFeeInput === ''
                    ? null
                    : filter_var($linkedFeeInput, FILTER_VALIDATE_INT);
                if ($title === '' || mb_strlen($title) > 200 || $body === ''
                    || mb_strlen($body) > 10000
                    || !in_array($audience, ['all', 'homeowners', 'tenants', 'block'], true)
                    || ($audience === 'block' && (!is_int($audienceBlock) || $audienceBlock < 1))
                    || ($audience !== 'block' && $audienceBlockInput !== '')
                    || !in_array($announcementAction, ['none', 'acknowledge', 'rsvp'], true)
                    || ($dueDate !== null && (!$this->validDate($dueDate) || $dueDate < date('Y-m-d')))
                    || ($announcementAction !== 'none' && $dueDate === null)
                    || ($linkedFeeInput !== '' && (!is_int($linkedFeeId) || $linkedFeeId < 1))) {
                    flash('error', 'Enter a valid announcement title, message, audience, and action details.');
                    redirect_to('index.php?page=admin&section=announcements');
                }
                try {
                    $this->portal->createAnnouncement(
                        $userId,
                        $title,
                        $body,
                        isset($_POST['is_pinned']),
                        $dueDate,
                        $audience,
                        $audienceBlock,
                        $announcementAction,
                        $linkedFeeId
                    );
                } catch (DomainException $exception) {
                    flash('error', $exception->getMessage());
                    redirect_to('index.php?page=admin&section=announcements');
                }
                flash('success', 'The announcement was published and residents were notified.');
                redirect_to('index.php?page=admin&section=announcements');

            case 'announcement-response':
                $this->requireRole(['resident']);
                $postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
                $response = (string) ($_POST['response'] ?? '');
                if (!$postId || !in_array($response, ['acknowledged', 'attending', 'not_attending'], true)) {
                    flash('error', 'Choose a valid announcement response.');
                    redirect_to('index.php?page=home');
                }
                try {
                    $this->portal->respondToAnnouncement($postId, $userId, $response);
                } catch (DomainException $exception) {
                    flash('error', $exception->getMessage());
                    redirect_to('index.php?page=home&post=' . $postId);
                }
                flash('success', $response === 'acknowledged'
                    ? 'Your acknowledgment was recorded.'
                    : 'Your RSVP was updated.');
                redirect_to('index.php?page=home&post=' . $postId);

            case 'submit-payment':
                $feeId = filter_var($_POST['fee_id'] ?? null, FILTER_VALIDATE_INT);
                $method = (string) ($_POST['method'] ?? '');
                $reference = trim((string) ($_POST['reference_no'] ?? ''));
                if (!$feeId || !in_array($method, ['cash', 'bank', 'e-wallet'], true)
                    || mb_strlen($reference) > 150) {
                    flash('error', 'Enter a valid payment method and reference number.');
                    redirect_to('index.php?page=bills');
                }
                $proofPath = store_private_upload($_FILES['proof_image'] ?? [], 'proofs', true);
                try {
                    $this->portal->submitPayment($userId, $feeId, $method, $reference, $proofPath);
                } catch (Throwable $exception) {
                    if ($proofPath !== null) {
                        @unlink(__DIR__ . '/../storage/' . $proofPath);
                    }
                    throw $exception;
                }
                flash('success', 'Payment proof submitted and is waiting for admin review.');
                redirect_to('index.php?page=bills');

            case 'demo-payment':
                $feeId = filter_var($_POST['fee_id'] ?? null, FILTER_VALIDATE_INT);
                if (!$feeId) {
                    json_response(['success' => false, 'message' => 'Choose a valid bill.'], 422);
                }
                try {
                    $payment = $this->portal->createDemoPayment($userId, (int) $feeId);
                } catch (DomainException $exception) {
                    json_response(['success' => false, 'message' => $exception->getMessage()], 409);
                }
                json_response([
                    'success' => true,
                    'reference_no' => $payment['reference_no'],
                    'message' => 'Demo payment submitted for admin review. No money was charged.',
                ]);

            case 'create-fee':
                $this->requireRole(['admin']);
                $title = trim((string) ($_POST['title'] ?? ''));
                $description = trim((string) ($_POST['description'] ?? ''));
                $amount = $this->validatedAmount($_POST['amount'] ?? null);
                $dueDate = (string) ($_POST['due_date'] ?? '');
                $type = (string) ($_POST['type'] ?? '');
                if ($title === '' || mb_strlen($title) > 150 || $amount === null
                    || !$this->validDate($dueDate)
                    || !in_array($type, ['monthly', 'special'], true)) {
                    flash('error', 'Enter a title, valid positive amount, due date, and fee type.');
                    redirect_to('index.php?page=admin&section=fees-payments');
                }
                $this->portal->createFee($userId, $title, $description, $amount, $dueDate, $type);
                flash('success', 'The fee has been created.');
                redirect_to('index.php?page=admin&section=fees-payments');

            case 'review-payment':
                $this->requireRole(['admin']);
                $paymentId = filter_var($_POST['payment_id'] ?? null, FILTER_VALIDATE_INT);
                $status = (string) ($_POST['status'] ?? '');
                if (!$paymentId || !in_array($status, ['verified', 'rejected'], true)) {
                    flash('error', 'The payment review details are invalid.');
                    redirect_to('index.php?page=admin&section=fees-payments');
                }
                if (!$this->portal->reviewPayment(
                    $paymentId,
                    $userId,
                    $status,
                    (string) ($_POST['remarks'] ?? '')
                )) {
                    flash('error', 'That payment was already reviewed or no longer exists.');
                } else {
                    flash('success', 'Payment marked as ' . $status . '.');
                }
                redirect_to('index.php?page=admin&section=fees-payments');

            case 'approve-resident':
                $this->requireRole(['admin']);
                $residentId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
                $status = (string) ($_POST['status'] ?? '');
                if (!$residentId || !in_array($status, ['approved', 'rejected'], true)) {
                    flash('error', 'The resident approval details are invalid.');
                    redirect_to('index.php?page=admin&section=resident-requests');
                }
                if (!$this->users->setResidentStatus($residentId, $status)) {
                    flash('error', 'That resident was already reviewed or no longer exists.');
                    redirect_to('index.php?page=admin&section=resident-requests');
                }
                if ($status === 'approved') {
                    $this->users->notify($residentId, 'announcement', 'Your Greenside Homes account has been approved.', '?page=home');
                }
                flash('success', 'Resident request marked as ' . $status . '.');
                redirect_to('index.php?page=admin&section=resident-requests');

            case 'review-tenant':
                if (!$this->canManageTenants($user)) {
                    http_response_code(403);
                    exit('Only homeowners can review tenant requests.');
                }
                $tenantId = filter_var($_POST['tenant_id'] ?? null, FILTER_VALIDATE_INT);
                $status = (string) ($_POST['status'] ?? '');
                if (!$tenantId || !in_array($status, ['approved', 'rejected'], true)) {
                    flash('error', 'The tenant review details are invalid.');
                    redirect_to('index.php?page=profile');
                }
                if (!$this->users->setTenantStatusForHomeowner((int) $tenantId, $userId, $status)) {
                    flash('error', 'That tenant request is no longer available for your home.');
                    redirect_to('index.php?page=profile');
                }
                if ($status === 'approved') {
                    $this->users->notify(
                        (int) $tenantId,
                        'announcement',
                        'Your Greenside Homes tenant account has been approved.',
                        '?page=home'
                    );
                }
                flash('success', 'Tenant request marked as ' . $status . '.');
                redirect_to('index.php?page=profile');

            case 'create-registration-code':
                $requestedLotId = $user['role'] === 'admin'
                    ? trim((string) ($_POST['lot_id'] ?? ''))
                    : null;
                try {
                    $code = $this->users->createRegistrationCode($userId, $requestedLotId);
                } catch (DomainException $exception) {
                    flash('error', $exception->getMessage());
                    redirect_to($user['role'] === 'admin'
                        ? 'index.php?page=admin&section=resident-requests'
                        : 'index.php?page=profile');
                }
                $lotId = $requestedLotId ?? (string) ($user['subdivision_lot_id'] ?? '');
                flash(
                    'success',
                    'One-time registration code for ' . $lotId . ': ' . $code
                    . '. Share it only with the intended registrant; it expires in 24 hours.'
                );
                redirect_to($user['role'] === 'admin'
                    ? 'index.php?page=admin&section=resident-requests'
                    : 'index.php?page=profile');

            case 'revoke-registration-code':
                $codeId = filter_var($_POST['code_id'] ?? null, FILTER_VALIDATE_INT);
                if (!$codeId || !$this->users->revokeRegistrationCode($userId, (int) $codeId)) {
                    flash('error', 'That registration code is no longer active or cannot be revoked by your account.');
                } else {
                    flash('success', 'Registration code revoked.');
                }
                redirect_to($user['role'] === 'admin'
                    ? 'index.php?page=admin&section=resident-requests'
                    : 'index.php?page=profile');

            case 'create-expense':
                $this->requireRole(['admin']);
                $description = trim((string) ($_POST['description'] ?? ''));
                $amount = $this->validatedAmount($_POST['amount'] ?? null);
                $category = trim((string) ($_POST['category'] ?? ''));
                $expenseDate = (string) ($_POST['expense_date'] ?? '');
                if ($description === '' || mb_strlen($description) > 10000 || $amount === null
                    || $category === '' || mb_strlen($category) > 100
                    || !$this->validDate($expenseDate)) {
                    flash('error', 'Enter an expense description, valid amount, category, and date.');
                    redirect_to('index.php?page=admin&section=expenses');
                }
                $receiptPath = store_private_upload($_FILES['receipt_image'] ?? [], 'expenses', false);
                $shareReceiptWithResidents = ($_POST['share_receipt'] ?? '') === '1';
                if ($shareReceiptWithResidents && $receiptPath === null) {
                    flash('error', 'Upload a receipt before sharing it with residents.');
                    redirect_to('index.php?page=admin&section=expenses');
                }
                try {
                    $this->portal->createExpense(
                        $userId,
                        $description,
                        $amount,
                        $category,
                        $expenseDate,
                        $receiptPath,
                        $shareReceiptWithResidents
                    );
                } catch (Throwable $exception) {
                    if ($receiptPath !== null) {
                        @unlink(__DIR__ . '/../storage/' . $receiptPath);
                    }
                    throw $exception;
                }
                flash('success', 'Expense recorded.');
                redirect_to('index.php?page=admin&section=expenses');

            case 'set-expense-receipt-sharing':
                $this->requireRole(['admin']);
                $expenseId = filter_var($_POST['expense_id'] ?? null, FILTER_VALIDATE_INT);
                $sharingChoice = $_POST['share_receipt'] ?? null;
                if (!$expenseId || !in_array($sharingChoice, ['0', '1'], true)
                    || !$this->portal->setExpenseReceiptSharing(
                        (int) $expenseId,
                        $userId,
                        $sharingChoice === '1'
                    )) {
                    flash('error', 'That expense receipt could not be updated.');
                } else {
                    flash(
                        'success',
                        $sharingChoice === '1'
                            ? 'Expense receipt shared with approved residents.'
                            : 'Expense receipt is now admin-only.'
                    );
                }
                redirect_to('index.php?page=admin&section=expenses');

            case 'paymongo-checkout':
                $feeId = filter_var($_POST['fee_id'] ?? null, FILTER_VALIDATE_INT);
                if (!$feeId) {
                    json_response(['success' => false, 'message' => 'Choose a valid fee.'], 422);
                }

                $payment = $this->portal->createPayMongoPayment($userId, (int) $feeId);
                $baseUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://')
                    . ($_SERVER['HTTP_HOST'] ?? '127.0.0.1:8080');
                $amountCentavos = (int) round(((float) $payment['amount']) * 100);
                $client = new PayMongoClient();
                $checkout = $client->createCheckout([
                    'send_email_receipt' => true,
                    'show_description' => true,
                    'show_line_items' => true,
                    'description' => 'Greenside Homes HOA - ' . $payment['title'],
                    'line_items' => [[
                        'amount' => $amountCentavos,
                        'currency' => 'PHP',
                        'name' => $payment['title'],
                        'quantity' => 1,
                    ]],
                    'payment_method_types' => ['gcash', 'paymaya', 'card'],
                    'success_url' => $baseUrl . '/index.php?action=paymongo-success',
                    'cancel_url' => $baseUrl . '/index.php?action=paymongo-cancel',
                    'metadata' => [
                        'payment_id' => (string) $payment['id'],
                        'fee_id' => (string) $feeId,
                        'user_id' => (string) $userId,
                        'environment' => 'test',
                    ],
                ]);
                $this->portal->setPayMongoCheckout(
                    (int) $payment['id'],
                    $checkout['id'],
                    $checkout['checkout_url']
                );
                json_response([
                    'success' => true,
                    'checkout_url' => $checkout['checkout_url'],
                ]);
        }

        http_response_code(404);
        echo 'Not found.';
        exit;
    }

    // Community comments: validate and create a resident comment.
    private function addComment(): never
    {
        verify_csrf();
        $postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
        $body = trim((string) ($_POST['body'] ?? ''));
        if (!$postId || $body === '' || mb_strlen($body) > 2000) {
            json_response(['error' => 'Enter a comment of up to 2,000 characters.'], 422);
        }
        try {
            $commentId = $this->portal->addComment($postId, (int) current_user()['id'], $body);
        } catch (DomainException $exception) {
            json_response(['error' => $exception->getMessage()], 404);
        }
        json_response([
            'success' => true,
            'id' => $commentId,
            'body' => $body,
            'full_name' => current_user()['full_name'],
            'created_at' => date('Y-m-d H:i:s'),
        ], 201);
    }

    private function toggleReaction(): never
    {
        verify_csrf();
        $postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$postId) {
            json_response(['error' => 'Choose a valid post.'], 422);
        }
        $type = in_array($_POST['type'] ?? '', ['upvote', 'downvote'], true) ? $_POST['type'] : 'upvote';
        try {
            $reaction = $this->portal->toggleReaction($postId, (int) current_user()['id'], $type);
        } catch (DomainException $exception) {
            json_response(['error' => $exception->getMessage()], 404);
        }
        json_response([
            'success' => true,
            ...$reaction,
        ]);
    }

    private function markNotificationsRead(): never
    {
        verify_csrf();
        $userId = (int) current_user()['id'];
        if (isset($_POST['notification_id'])) {
            $id = filter_var($_POST['notification_id'], FILTER_VALIDATE_INT);
            if (!$id) {
                json_response(['error' => 'Choose a valid notification.'], 422);
            }
            $this->portal->markNotificationRead($id, $userId);
        } else {
            $this->portal->markAllNotificationsRead($userId);
        }
        json_response(['success' => true]);
    }

    private function showReceipt(): never
    {
        $user = current_user();
        $isReviewer = $this->canReviewPayments($user);
        $receipt = $this->portal->findReceipt(
            (int) ($_GET['id'] ?? 0),
            (int) $user['id'],
            $isReviewer
        );
        if ($receipt === null || !$receipt['proof_image']) {
            http_response_code(404);
            exit('Receipt not found.');
        }
        $path = realpath(__DIR__ . '/../storage/' . $receipt['proof_image']);
        $storage = realpath(__DIR__ . '/../storage');
        if ($path === false || $storage === false
            || !str_starts_with($path, $storage . DIRECTORY_SEPARATOR)
            || !is_file($path)) {
            http_response_code(404);
            exit('Receipt not found.');
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)) {
            http_response_code(415);
            exit('Unsupported receipt type.');
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($path));
        header('Content-Disposition: inline; filename="payment-receipt"');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    private function showExpenseReceipt(): never
    {
        $user = current_user();
        if (!in_array($user['role'], ['admin', 'resident'], true)) {
            http_response_code(403);
            exit('You do not have permission to view expense receipts.');
        }

        $expenseId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        $receiptPath = $expenseId
            ? $this->portal->findExpenseReceipt((int) $expenseId, (int) $user['id'])
            : null;
        if ($receiptPath === null
            || !preg_match('#\Aexpenses/[a-f0-9]{48}\.(?:jpg|png|webp|pdf)\z#D', $receiptPath)) {
            http_response_code(404);
            exit('Expense receipt not found.');
        }

        $storage = realpath(__DIR__ . '/../storage');
        $path = realpath(__DIR__ . '/../storage/' . $receiptPath);
        if ($path === false || $storage === false
            || !str_starts_with($path, $storage . DIRECTORY_SEPARATOR)
            || !is_file($path)) {
            http_response_code(404);
            exit('Expense receipt not found.');
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)) {
            http_response_code(415);
            exit('Unsupported expense receipt type.');
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($path));
        header('Content-Disposition: inline; filename="expense-receipt"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    private function showPostImage(): never
    {
        $postId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        $viewer = current_user();
        $imagePath = $postId
            ? $this->portal->postImagePath(
                (int) $postId,
                (int) $viewer['id'],
                $viewer['role'] === 'admin'
            )
            : null;
        if ($imagePath === null
            || !preg_match('#\Aposts/[a-f0-9]{48}\.(?:jpg|png|webp)\z#D', $imagePath)) {
            http_response_code(404);
            exit('Post image not found.');
        }

        $storage = realpath(__DIR__ . '/../storage');
        $path = realpath(__DIR__ . '/../storage/' . $imagePath);
        if ($path === false || $storage === false
            || !str_starts_with($path, $storage . DIRECTORY_SEPARATOR)
            || !is_file($path)) {
            http_response_code(404);
            exit('Post image not found.');
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            http_response_code(415);
            exit('Unsupported post image type.');
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($path));
        header('Content-Disposition: inline; filename="community-post-image"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    private function showOwnershipProof(): never
    {
        $user = current_user();
        if ($user['role'] !== 'admin') {
            http_response_code(403);
            exit('You do not have permission to view ownership proofs.');
        }

        $userId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        $proof = $userId
            ? $this->users->pendingHomeownerProof((int) $userId)
            : null;
        if ($proof === null) {
            http_response_code(404);
            exit('Ownership proof not found.');
        }

        $storage = realpath(__DIR__ . '/../storage');
        $path = realpath(__DIR__ . '/../storage/' . $proof['ownership_proof']);
        if ($path === false || $storage === false
            || !str_starts_with($path, $storage . DIRECTORY_SEPARATOR)
            || !is_file($path)) {
            http_response_code(404);
            exit('Ownership proof not found.');
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $extensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
        ];
        if (!is_string($mime) || !isset($extensions[$mime])) {
            http_response_code(415);
            exit('Unsupported ownership proof type.');
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($path));
        $downloadName = $proof['ownership_proof_name'];
        if (!is_string($downloadName) || $downloadName === '') {
            $downloadName = 'ownership-proof.' . $extensions[$mime];
        }
        $downloadName = basename(str_replace('\\', '/', $downloadName));
        $downloadName = preg_replace('/[\x00-\x1F\x7F]/', '', $downloadName) ?? '';
        if ($downloadName === '') {
            $downloadName = 'ownership-proof.' . $extensions[$mime];
        }
        $asciiDownloadName = preg_replace('/[^A-Za-z0-9._-]/', '', $downloadName) ?? '';
        if ($asciiDownloadName === '') {
            $asciiDownloadName = 'ownership-proof.' . $extensions[$mime];
        }
        header(
            'Content-Disposition: inline; filename="' . $asciiDownloadName
            . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName)
        );
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    private function deleteOwnershipProof(string $relativePath): void
    {
        if (!preg_match('#\Aownership-proofs/[a-f0-9]{48}\.(?:jpg|png|webp|pdf)\z#D', $relativePath)) {
            throw new DomainException('The ownership proof path is invalid.');
        }

        $storage = realpath(__DIR__ . '/../storage');
        $directoryPath = __DIR__ . '/../storage/ownership-proofs';
        $directory = realpath($directoryPath);
        if ($storage === false) {
            throw new DomainException('The ownership proof storage directory is unavailable.');
        }
        if ($directory === false) {
            if (!file_exists($directoryPath)) {
                return;
            }
            throw new DomainException('The ownership proof storage directory is unavailable.');
        }
        if (dirname($directory) !== $storage) {
            throw new DomainException('The ownership proof storage directory is invalid.');
        }

        $fileName = substr($relativePath, strlen('ownership-proofs/'));
        $path = $directory . DIRECTORY_SEPARATOR . $fileName;
        if (is_link($path)) {
            throw new DomainException('The ownership proof file path is invalid.');
        }
        if (!file_exists($path)) {
            return;
        }
        if (!is_file($path) || !unlink($path)) {
            throw new DomainException('The ownership proof file could not be deleted.');
        }
    }

    private function cleanupReviewedOwnershipProofs(): bool
    {
        $allDeleted = true;
        foreach ($this->users->reviewedHomeownerProofs() as $proof) {
            try {
                $relativePath = $proof['ownership_proof'];
                $this->deleteOwnershipProof($relativePath);
                $this->users->clearReviewedOwnershipProof((int) $proof['id'], $relativePath);
            } catch (DomainException $exception) {
                error_log('Ownership proof cleanup failed: ' . $exception->getMessage());
                $allDeleted = false;
            }
        }

        return $allDeleted;
    }

    private function validatedAmount(mixed $value): ?string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }
        $amount = trim((string) $value);
        if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $amount) || (float) $amount <= 0) {
            return null;
        }

        return number_format((float) $amount, 2, '.', '');
    }

    private function validDate(string $date): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    private function requireRole(array $roles): void
    {
        if (!in_array(current_user()['role'], $roles, true)) {
            http_response_code(403);
            exit('You do not have permission to perform this action.');
        }
    }

    private function canManageResidents(array $user): bool
    {
        return $user['role'] === 'admin';
    }

    private function canReviewPayments(array $user): bool
    {
        return $user['role'] === 'admin';
    }

    private function canManageExpenses(array $user): bool
    {
        return $user['role'] === 'admin';
    }

    private function canAccessAdmin(array $user): bool
    {
        return $user['role'] === 'admin';
    }

    /** Returns whether the user is a homeowner allowed to review tenant requests. */
    private function canManageTenants(array $user): bool
    {
        return $user['role'] === 'resident' && $user['occupancy_type'] === 'homeowner';
    }

    private function handlePayMongoWebhook(): never
    {
        $rawBody = (string) file_get_contents('php://input');
        $signature = $_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? null;
        $client = new PayMongoClient();
        if (!$client->verifyWebhookSignature($rawBody, is_string($signature) ? $signature : null)) {
            json_response(['success' => false, 'message' => 'Invalid webhook signature.'], 401);
        }

        $event = json_decode($rawBody, true);
        if (!is_array($event)) {
            json_response(['success' => false, 'message' => 'Invalid webhook payload.'], 400);
        }

        $type = (string) ($event['data']['attributes']['type']
            ?? $event['data']['type']
            ?? '');
        if (!str_contains($type, 'payment.paid') && !str_contains($type, 'checkout_session.payment')) {
            json_response(['success' => true, 'ignored' => true]);
        }

        $paymentId = null;
        $checkoutId = null;
        $walk = static function (mixed $value) use (&$walk, &$paymentId, &$checkoutId): void {
            if (!is_array($value)) {
                return;
            }
            foreach ($value as $key => $child) {
                if ((string) $key === 'payment_id' && is_scalar($child)) {
                    $paymentId = filter_var((string) $child, FILTER_VALIDATE_INT) ?: null;
                }
                if ((string) $key === 'checkout_session_id' && is_scalar($child)) {
                    $checkoutId = (string) $child;
                }
                if ((string) $key === 'checkout_session' && is_array($child)) {
                    $id = $child['data']['id'] ?? $child['id'] ?? null;
                    if (is_scalar($id)) {
                        $checkoutId = (string) $id;
                    }
                }
                $walk($child);
            }
        };
        $walk($event);

        $this->portal->verifyPayMongoPayment($checkoutId, $paymentId);
        json_response(['success' => true, 'received' => true]);
    }
}
