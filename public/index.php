<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

$route = (string) ($_GET['r'] ?? 'home');
$route = preg_replace('/[^a-z0-9-]/', '', strtolower($route)) ?: 'home';

try {
    if (in_array($route, ['dashboard', 'admin-dashboard', 'transactions', 'admin-transactions', 'transaction-details', 'admin-transaction'], true) && Auth::check()) {
        processDueTransfers();
    }

    switch ($route) {
        case 'home': (new PageController())->home(); break;
        case 'about': (new PageController())->about(); break;
        case 'security': (new PageController())->security(); break;
        case 'contact': (new PageController())->contact(); break;
        case 'login': (new AuthController())->login(); break;
        case 'register': (new AuthController())->register(); break;
        case 'logout': (new AuthController())->logout(); break;

        case 'dashboard': (new CustomerController())->dashboard(); break;
        case 'accounts': (new CustomerController())->accounts(); break;
        case 'transfer':
            $controller = new CustomerController();
            if (isPost()) $controller->transferStore(); else $controller->transferForm();
            break;
        case 'deposit':
        case 'withdrawal':
            $controller = new CustomerController();
            if (isPost()) $controller->adjustmentStore(); else $controller->adjustmentForm($route);
            break;
        case 'transactions': (new CustomerController())->transactions(); break;
        case 'transaction-details': (new CustomerController())->show(); break;
        case 'cancel-transaction': (new CustomerController())->cancel(); break;
        case 'statement': (new CustomerController())->statement(); break;
        case 'export-transactions': (new CustomerController())->exportTransactions(); break;
        case 'beneficiaries': (new CustomerController())->beneficiaries(); break;
        case 'save-beneficiary': (new CustomerController())->saveBeneficiary(); break;
        case 'delete-beneficiary': (new CustomerController())->deleteBeneficiary(); break;
        case 'transaction-status': (new CustomerController())->statusApi(); break;
        case 'live-stats': (new CustomerController())->liveApi(); break;

        case 'profile': (new AuthController())->profile(); break;
        case 'change-password': (new AuthController())->changePassword(); break;
        case 'change-pin': (new AuthController())->changePin(); break;
        case 'notifications': (new AuthController())->notifications(); break;

        case 'admin-dashboard': (new AdminController())->dashboard(); break;
        case 'admin-customers': (new AdminController())->customers(); break;
        case 'admin-customer': (new AdminController())->customerDetails(); break;
        case 'admin-update-customer': (new AdminController())->updateCustomer(); break;
        case 'admin-accounts': (new AdminController())->accounts(); break;
        case 'admin-create-account': (new AdminController())->createAccount(); break;
        case 'admin-update-account': (new AdminController())->updateAccount(); break;
        case 'admin-transactions': (new AdminController())->transactions(); break;
        case 'admin-transaction': (new AdminController())->transactionDetails(); break;
        case 'admin-review-transaction': (new AdminController())->reviewTransaction(); break;
        case 'admin-reports': (new AdminController())->reports(); break;
        case 'admin-messages': (new AdminController())->messages(); break;
        case 'admin-update-message': (new AdminController())->updateMessage(); break;
        case 'admin-settings': (new AdminController())->settings(); break;
        case 'admin-update-settings': (new AdminController())->updateSettings(); break;
        case 'admin-activity': (new AdminController())->activity(); break;
        case 'process-scheduled':
            $admin = Auth::requireRole('admin');
            if (!isPost()) redirect('admin-transactions');
            verifyCsrf();
            $results = processDueTransfers();
            logActivity('scheduled_process', 'Manually processed ' . count($results) . ' due scheduled transfers', (int) $admin['id']);
            flash('success', count($results) . ' due scheduled transfer(s) processed. Items that fail validation remain scheduled for administrator review.');
            redirect('admin-transactions');
            break;

        default:
            http_response_code(404);
            render('errors/404');
    }
} catch (DomainException $exception) {
    http_response_code(422);
    $errorUser = null;
    try { $errorUser = Auth::user(); } catch (Throwable $ignored) { }
    render('errors/422', ['errorMessage' => $exception->getMessage(), 'user' => $errorUser]);
} catch (Throwable $exception) {
    error_log('NexaBank request failed: ' . $exception->getMessage() . "\n" . $exception->getTraceAsString());
    http_response_code(500);
    if (!headers_sent()) {
        $errorUser = null;
        try { $errorUser = Auth::user(); } catch (Throwable $ignored) { }
        render('errors/500', ['errorMessage' => APP_DEBUG ? $exception->getMessage() : null, 'user' => $errorUser]);
    } else {
        echo 'The request could not be completed. Check the protected application log.';
    }
}
