<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Client\NewContent\NewContentTierController;
use App\Http\Controllers\Client\NewContent\NewContentOrderController;
use App\Http\Controllers\Client\NewContent\NewContentOrderUpdateController;
use App\Http\Controllers\Client\NewContent\NewContentOrderReportController;
use App\Http\Controllers\Admin\BacklinkOrder\BacklinkOrderController as AdminBacklinkOrderController;
use App\Http\Controllers\Admin\ContentRefresh\AdminContentRefreshTierController;
use App\Http\Controllers\Admin\NewsPlacement\NewsPlacementController as AdminNewsPlacementController;
use App\Http\Controllers\Admin\Coupon\CouponController as AdminCouponController;
use App\Http\Controllers\Admin\GiftCardReward\GiftCardRewardClaimController as AdminGiftCardRewardClaimController;
use App\Http\Controllers\Admin\Discount\AdminDiscountController;
use App\Http\Controllers\Admin\Transaction\AdminTransactionController;
use App\Http\Controllers\Client\Discount\DiscountController as ClientDiscountController;
use App\Http\Controllers\Admin\Dashboard\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\LinkBuilding\AdminLinkBuildingTierController;
use App\Http\Controllers\Admin\LinkBuilding\LinkBuildingArticleDocController;
use App\Http\Controllers\Admin\LinkBuilding\LinkBuildingOrderHistoryController;
use App\Http\Controllers\Admin\LinkBuilding\LinkBuildingOrdersDashboardController;
use App\Http\Controllers\Admin\LinkBuilding\LinkBuildingOrderSavedFilterController;
use App\Http\Controllers\Admin\LinkBuilding\LinkBuildingOrderFilterPreferenceController;
use App\Http\Controllers\Admin\LinkBuilding\LinkBuildingOrderSheetFormulaController;
use App\Http\Controllers\Admin\LinkBuilding\LinkBuildingPartnerMetricsController;
use App\Http\Controllers\Admin\News\NewsController as AdminNewsController;
use App\Http\Controllers\Admin\Resource\AdminResourceController;
use App\Http\Controllers\Admin\Resource\AdminResourceFileController;
use App\Http\Controllers\Admin\Invitation\InvitationController as AdminInvitationController;
use App\Http\Controllers\Admin\Notification\NotificationController as AdminNotificationController;
use App\Http\Controllers\Admin\Invoice\InvoiceController as AdminInvoiceController;
use App\Http\Controllers\Admin\Invoice\InvoiceShareLinkController as AdminInvoiceShareLinkController;
use App\Http\Controllers\Admin\LinkBuilding\OrderController as AdminLinkBuildingOrderController;
use App\Http\Controllers\Admin\LinkBuilding\OrderUpdateController as AdminOrderUpdateController;
use App\Http\Controllers\Admin\ContentOptimization\AdminContentOptimizationTierController;
use App\Http\Controllers\Admin\ContentOptimization\AdminContentOptimizationOrderController;
use App\Http\Controllers\Admin\NewContent\AdminNewContentTierController;
use App\Http\Controllers\Admin\NewContent\AdminNewContentOrderController;
use App\Http\Controllers\Admin\NewContent\AdminNewContentIntakeRowController;
use App\Http\Controllers\Admin\Order\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\Order\OriginalOrderController as AdminOriginalOrderController;
use App\Http\Controllers\Admin\Order\OrderReportController as AdminOrderReportController;
use App\Http\Controllers\Admin\Order\ReportTableController as AdminReportTableController;
use App\Http\Controllers\Admin\Order\ReportRowController as AdminReportRowController;
use App\Http\Controllers\Admin\Tracking\TrackingController as AdminTrackingController;
use App\Http\Controllers\Admin\WebSocket\WebSocketController as AdminWebSocketController;
use App\Http\Controllers\Admin\Organization\OrganizationController as AdminOrganizationController;
use App\Http\Controllers\Admin\Role\RoleController;
use App\Http\Controllers\Admin\Service\ServiceController as AdminServiceController;
use App\Http\Controllers\Admin\User\UserController as AdminUserController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\BroadcastAuthController;
use App\Http\Controllers\Client\Coupon\CouponValidationController;
use App\Http\Controllers\Client\GiftCardReward\GiftCardRewardController;
use App\Http\Controllers\Client\News\NewsController;
use App\Http\Controllers\Client\Resource\ResourceController;
use App\Http\Controllers\Client\Stripe\StripeController;
use App\Http\Controllers\Client\PaymentProfile\PaymentProfileController;
use App\Http\Controllers\Client\LinkBuilding\InvoiceController;
use App\Http\Controllers\Client\LinkBuilding\CartController;
use App\Http\Controllers\Client\LinkBuilding\OrderController as LinkBuildingOrderController;
use App\Http\Controllers\Client\LinkBuilding\OrderPlacementsController as LinkBuildingOrderPlacementsController;
use App\Http\Controllers\Client\LinkBuilding\DeliverableController as LinkBuildingDeliverableController;
use App\Http\Controllers\Client\LinkBuilding\OrderReportController as ClientOrderReportController;
use App\Http\Controllers\Client\LinkBuilding\OrderUpdateController as ClientOrderUpdateController;
use App\Http\Controllers\Client\Notification\NotificationController;
use App\Http\Controllers\Client\Notification\NotificationPreferenceController;
use App\Http\Controllers\Client\Organization\OrganizationController;
use App\Http\Controllers\Client\ScheduledCall\ScheduledCallController;
use App\Http\Controllers\Client\ScheduledCall\AppointmentController as ScheduledCallAppointmentController;
use App\Http\Controllers\Profile\PasswordController;
use App\Http\Controllers\Profile\ProfileController;
use App\Http\Controllers\Profile\ProfilePhotoController;
use App\Http\Controllers\Admin\SmeContent\SmeAuthoredServiceController;
use App\Http\Controllers\Admin\SmeContent\SmeCollaborationServiceController;
use App\Http\Controllers\Admin\SmeContent\SmeEnhancedServiceController;
use App\Http\Controllers\Admin\SmeAppointment\AdminSmeAppointmentController;
use App\Http\Controllers\Client\SmeAppointment\SmeAppointmentController;
use App\Http\Controllers\Admin\PremiumMentions\AdminPremiumMentionsPlanController;
use App\Http\Controllers\Admin\PremiumMentions\AdminPremiumMentionsAppointmentController;
use App\Http\Controllers\Client\PremiumMentions\AppointmentController as PremiumMentionsAppointmentController;
use App\Http\Controllers\Client\PremiumMentions\OrderController as PremiumMentionsOrderController;
use App\Http\Controllers\Client\PremiumMentions\PlanController as PremiumMentionsPlanController;
use App\Http\Controllers\Client\SmeContent\AuthoredContentController;
use App\Http\Controllers\Client\SmeContent\InternalCollaborationController;
use App\Http\Controllers\Client\SmeContent\EnhancedContentController;
use App\Http\Controllers\Client\SupportTicket\SupportTicketController;
use App\Http\Controllers\Admin\SupportTicket\AdminSupportTicketController;
use App\Http\Controllers\Client\Team\TeamController;
use App\Http\Controllers\Client\Team\TeamInvitationController;
use App\Http\Controllers\Client\Team\TeamMemberController;
use App\Http\Controllers\Admin\ContentBrief\AdminContentBriefTierController;
use App\Http\Controllers\Admin\ContentBrief\AdminContentBriefOrderController;
use App\Http\Controllers\Admin\SeoPackages\AdminSeoPackageController;
use App\Http\Controllers\Admin\SeoPackages\AdminSeoPackageComparisonController;
use App\Http\Controllers\Admin\Client\ClientInvitationController as AdminClientInvitationController;
use App\Http\Controllers\Auth\AcceptClientInvitationController;
use App\Http\Controllers\Admin\SeoPackages\AdminSeoPackageAppointmentController;
use App\Http\Controllers\Admin\SeoPackages\AdminSeoPackageSubscriptionController;
use App\Http\Controllers\Admin\ScheduledCall\AdminScheduledCallAppointmentController;
use App\Http\Controllers\Client\SeoPackages\SeoPackageSubscriptionController;
use App\Http\Controllers\Client\ContentBrief\ContentBriefTierController;
use App\Http\Controllers\Client\ContentBrief\ContentBriefOrderController;
use App\Http\Controllers\Client\ContentBrief\ContentBriefOrderUpdateController;
use App\Http\Controllers\Client\ContentBrief\ContentBriefOrderReportController;
use App\Http\Controllers\Client\ContentOptimization\ContentOptimizationTierController;
use App\Http\Controllers\Client\ContentOptimization\ContentOptimizationOrderController;
use App\Http\Controllers\Client\ContentOptimization\ContentOptimizationOrderUpdateController;
use App\Http\Controllers\Client\ContentOptimization\ContentOptimizationOrderReportController;
use App\Http\Controllers\Client\Cart\CartController as UnifiedCartController;
use App\Http\Controllers\Client\Cart\DeferredCartController;
use App\Http\Controllers\Client\ContentRefresh\ContentRefreshTierController;
use App\Http\Controllers\Client\LinkBuilding\LinkBuildingTierController;
use App\Http\Controllers\Client\SeoPackages\SeoPackageController;
use App\Http\Controllers\Client\SeoPackages\SeoPackageComparisonController;
use App\Http\Controllers\Client\SeoPackages\SeoPackageAppointmentController;
use App\Http\Controllers\Client\SeoPackages\SeoSubscriptionController;
use App\Http\Controllers\Client\PurchaseGroup\PurchaseGroupController;
use App\Http\Controllers\Client\OrderComment\ClientOrderBasedCommentController;
use App\Http\Controllers\Client\Order\OrderDetailsController as ClientOrderDetailsController;
use App\Http\Controllers\Admin\Order\OrderDetailsController as AdminOrderDetailsController;
use App\Http\Controllers\OrderSession\OrderCommentController;
use App\Http\Controllers\OrderSession\OrderSessionCommentController;
use App\Http\Controllers\Admin\OrderComment\AdminOrderSessionCommentController;
use App\Http\Controllers\Admin\OrderComment\AdminOrderBasedCommentController;
use App\Http\Controllers\Admin\OrderComment\AdminOrderCommentController;
use App\Http\Controllers\Admin\EmailNotification\EmailNotificationSettingController;
use App\Http\Controllers\Admin\EmailNotification\EmailInterceptSettingController;
use App\Http\Controllers\Admin\EmailNotification\EmailTypeSettingController;
use App\Http\Controllers\Admin\EmailNotification\UserEmailPreferenceController;
use App\Http\Controllers\Admin\Client\AdminClientController;
use App\Http\Controllers\Admin\Impersonation\ImpersonationController;
use App\Http\Controllers\Admin\Team\AdminTeamController as AdminTeamController;
use App\Http\Controllers\Admin\Credits\AdminCreditStatsController;
use App\Http\Controllers\Admin\Credits\AdminCreditUserSearchController;
use App\Http\Controllers\Admin\Credits\AdminCreditAssignController;
use App\Http\Controllers\Admin\Credits\AdminCreditTransactionController;
use App\Http\Controllers\Admin\Credits\AdminCreditPurchaseController;
use App\Http\Controllers\Client\Credits\CreditBalanceController;
use App\Http\Controllers\Client\Credits\CreditBalanceSummaryController;
use App\Http\Controllers\Client\Credits\CreditTransactionController;
use App\Http\Controllers\Client\Credits\CreditPayController;
use App\Http\Controllers\Client\Credits\CreditApplyDiscountController;
use App\Http\Controllers\Client\Credits\CreditPackagesController;
use App\Http\Controllers\Client\Credits\CreditPurchaseController;
use App\Http\Controllers\Client\Credits\CreditPurchaseHistoryController;
use App\Http\Controllers\Invoice\InvoicePayController;
use App\Http\Controllers\Invoice\InvoicePaymentIntentController;
use App\Http\Controllers\Public\PublicInvoiceController;
use App\Http\Controllers\Public\PublicTierController;

// ─── Google OAuth routes (browser redirect flow, no JSON middleware) ──────────
Route::prefix('auth/google')->group(function () {
    Route::get('redirect', [GoogleAuthController::class, 'redirect']);
    Route::get('callback', [GoogleAuthController::class, 'callback']);
});

// ─── Auth routes ──────────────────────────────────────────────────────────────
Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
    Route::post('2fa-challenge', [AuthController::class, 'twoFactorChallenge']);
    Route::post('forgot-password', [PasswordResetController::class, 'forgotPassword']);
    Route::post('reset-password',  [PasswordResetController::class, 'resetPassword']);

    Route::middleware(['auth:api', 'active'])->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('refresh', [AuthController::class, 'refresh']);
    });
});

// ─── Public news feed (no auth required) ─────────────────────────────────────
Route::get('/news', [NewsController::class, 'index']);
Route::get('/news/{id}', [NewsController::class, 'show']);

// ─── Public invoice view & unified pay (no auth required) ────────────────────
Route::get('/invoices/{invoice_id}/view', [PublicInvoiceController::class, 'show']);
// Handles both authenticated (Endpoint 3) and public share-link (Endpoint 6) pay flows.
// The controller inspects the Authorization header to select the correct flow.
Route::post('/invoices/{unique_id}/pay', [InvoicePayController::class, 'pay']);
// Card-only PaymentIntent for the invoice pay page (same dual auth/public flow as /pay).
Route::post('/invoices/{unique_id}/payment-intent', [InvoicePaymentIntentController::class, 'store'])
    ->middleware('throttle:20,1');

// ─── Public tier catalog (no auth required) ──────────────────────────────────
// Read-only pricing lookup for external sites (marketing site cart). Never a
// checkout trust boundary — see PublicTierController docblock.
Route::get('/public/tiers/{product_type}', [PublicTierController::class, 'index'])
    ->middleware('throttle:60,1');

// ─── Admin public routes (no auth required) ───────────────────────────────────
Route::prefix('admin')->group(function () {
    Route::prefix('invitations')->group(function () {
        Route::get('{token}/validate', [AdminInvitationController::class, 'validateToken']);
        Route::post('accept', [AdminInvitationController::class, 'accept']);
    });

    // News placements CSV export — auth handled via ?token= query parameter
    Route::get('news-placements/export', [AdminNewsPlacementController::class, 'export']);
});

// ─── Client invitation public routes (no auth required) ──────────────────────
Route::prefix('client-invitations')->group(function () {
    Route::get('{token}/validate', [AcceptClientInvitationController::class, 'validateToken']);
    Route::post('accept', [AcceptClientInvitationController::class, 'accept']);
});

// ─── Authenticated routes ─────────────────────────────────────────────────────
Route::middleware(['auth:api', 'active'])->group(function () {

    // ── Admin routes (/admin/*) ────────────────────────────────────────────────
    Route::prefix('admin')->group(function () {

        // Role management — super_admin and owner only
        Route::middleware('role:super_admin,owner')->prefix('roles')->group(function () {
            Route::get('/', [RoleController::class, 'index']);
            Route::post('/users/{user}/assign', [RoleController::class, 'assignRole']);
            Route::post('/users/{user}/revoke', [RoleController::class, 'revokeRole']);
        });

        // Link building orders — super_admin only
        Route::middleware('role:super_admin')->prefix('link-building')->group(function () {
            Route::get('orders', [AdminLinkBuildingOrderController::class, 'index']);
        });

        // Order tracking dashboard — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('tracking')->group(function () {
            Route::get('orders', [AdminTrackingController::class, 'orders']);
            Route::get('orders/{id}', [AdminTrackingController::class, 'show']);
        });

        // WebSocket test panel — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('websocket')->group(function () {
            Route::get('status',    [AdminWebSocketController::class, 'status']);
            Route::post('broadcast', [AdminWebSocketController::class, 'broadcast']);
            Route::get('channels',  [AdminWebSocketController::class, 'channels']);
        });

        // Admin notifications — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('notifications')->group(function () {
            Route::get('/', [AdminNotificationController::class, 'index']);
            Route::get('/unread-count', [AdminNotificationController::class, 'unreadCount']);
            Route::patch('/read-all', [AdminNotificationController::class, 'markAllAsRead']);
            Route::patch('/{notification}/read', [AdminNotificationController::class, 'markAsRead']);
            Route::patch('/{notification}/archive', [AdminNotificationController::class, 'archive']);
            Route::patch('/{notification}/unarchive', [AdminNotificationController::class, 'unarchive']);
        });

        // Scheduled Call Appointments — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('scheduled-calls/appointments')->group(function () {
            Route::get('stats',                          [AdminScheduledCallAppointmentController::class, 'stats']);
            Route::get('export',                         [AdminScheduledCallAppointmentController::class, 'export']);
            Route::get('/',                              [AdminScheduledCallAppointmentController::class, 'index']);
            Route::get('{appointment_id}',               [AdminScheduledCallAppointmentController::class, 'show']);
            Route::patch('{appointment_id}/status',      [AdminScheduledCallAppointmentController::class, 'updateStatus']);
            Route::put('{appointment_id}',               [AdminScheduledCallAppointmentController::class, 'update']);
            Route::delete('{appointment_id}',            [AdminScheduledCallAppointmentController::class, 'destroy']);
        });

        // SME Appointments — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('sme-content/appointments')->group(function () {
            Route::get('stats',                          [AdminSmeAppointmentController::class, 'stats']);
            Route::get('export',                         [AdminSmeAppointmentController::class, 'export']);
            Route::get('/',                              [AdminSmeAppointmentController::class, 'index']);
            Route::get('{appointment_id}',               [AdminSmeAppointmentController::class, 'show']);
            Route::patch('{appointment_id}/status',      [AdminSmeAppointmentController::class, 'updateStatus']);
            Route::put('{appointment_id}',               [AdminSmeAppointmentController::class, 'update']);
            Route::delete('{appointment_id}',            [AdminSmeAppointmentController::class, 'destroy']);
        });

        // SEO Packages — read (super_admin, admin, staff) / write (super_admin, admin)
        Route::middleware('role:super_admin,admin,staff')->prefix('seo-packages')->group(function () {
            // Appointments — stats and export must be before {appointment_id} wildcard
            Route::prefix('appointments')->group(function () {
                Route::get('stats',                     [AdminSeoPackageAppointmentController::class, 'stats']);
                Route::get('export',                    [AdminSeoPackageAppointmentController::class, 'export']);
                Route::get('/',                         [AdminSeoPackageAppointmentController::class, 'index']);
                Route::get('{appointment_id}',          [AdminSeoPackageAppointmentController::class, 'show']);
                Route::put('{appointment_id}',          [AdminSeoPackageAppointmentController::class, 'update']);
                Route::patch('{appointment_id}/status', [AdminSeoPackageAppointmentController::class, 'updateStatus']);
                Route::delete('{appointment_id}',       [AdminSeoPackageAppointmentController::class, 'destroy']);
            });

            // Subscriptions
            Route::prefix('subscriptions')->group(function () {
                Route::get('stats',            [AdminSeoPackageSubscriptionController::class, 'stats']);
                Route::get('payment-profiles', [AdminSeoPackageSubscriptionController::class, 'paymentProfiles']);
                Route::get('/',                [AdminSeoPackageSubscriptionController::class, 'index']);
                Route::get('{id}',             [AdminSeoPackageSubscriptionController::class, 'show'])->whereNumber('id');
                Route::get('{id}/payment-profiles', [AdminSeoPackageSubscriptionController::class, 'subscriptionPaymentProfiles'])->whereNumber('id');
                Route::patch('{id}/cancel',    [AdminSeoPackageSubscriptionController::class, 'cancel'])->whereNumber('id');
            });

            Route::get('comparison', [AdminSeoPackageComparisonController::class, 'index']);

            Route::get('/',     [AdminSeoPackageController::class, 'index']);
            Route::get('/{id}', [AdminSeoPackageController::class, 'show']);
        });
        Route::middleware('role:super_admin,admin')->prefix('seo-packages')->group(function () {
            Route::prefix('subscriptions')->group(function () {
                Route::post('/',          [AdminSeoPackageSubscriptionController::class, 'store']);
                Route::patch('{id}',      [AdminSeoPackageSubscriptionController::class, 'update'])->whereNumber('id');
                Route::post('{id}/charge', [AdminSeoPackageSubscriptionController::class, 'charge'])->whereNumber('id');
                Route::post('{id}/payment-link', [AdminSeoPackageSubscriptionController::class, 'paymentLink'])->whereNumber('id');
            });

            Route::put('comparison', [AdminSeoPackageComparisonController::class, 'update']);

            Route::post('/',       [AdminSeoPackageController::class, 'store']);
            Route::patch('/{id}',  [AdminSeoPackageController::class, 'update']);
            Route::delete('/{id}', [AdminSeoPackageController::class, 'destroy']);
        });

        // Premium Mentions — read (super_admin, admin, staff) / write plans (super_admin, admin)
        Route::middleware('role:super_admin,admin,staff')->prefix('premium-mentions')->group(function () {
            // Plans — read only
            Route::get('plans',      [AdminPremiumMentionsPlanController::class, 'index']);
            Route::get('plans/{id}', [AdminPremiumMentionsPlanController::class, 'show']);

            // Appointments (B1–B5) — stats must be registered before {id}
            Route::get('appointments',         [AdminPremiumMentionsAppointmentController::class, 'index']);
            Route::get('appointments/stats',   [AdminPremiumMentionsAppointmentController::class, 'stats']);
            Route::get('appointments/{id}',    [AdminPremiumMentionsAppointmentController::class, 'show']);
            Route::put('appointments/{id}',    [AdminPremiumMentionsAppointmentController::class, 'update']);
            Route::delete('appointments/{id}', [AdminPremiumMentionsAppointmentController::class, 'destroy']);
        });
        Route::middleware('role:super_admin,admin')->prefix('premium-mentions')->group(function () {
            // Plans — write
            Route::post('plans',        [AdminPremiumMentionsPlanController::class, 'store']);
            Route::patch('plans/{id}',  [AdminPremiumMentionsPlanController::class, 'update']);
            Route::delete('plans/{id}', [AdminPremiumMentionsPlanController::class, 'destroy']);
        });

        // SME Content service tiers — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('sme-content')->group(function () {
            Route::get('collaboration-services',                [SmeCollaborationServiceController::class, 'index']);
            Route::post('collaboration-services',               [SmeCollaborationServiceController::class, 'store']);
            Route::put('collaboration-services/{service_id}',   [SmeCollaborationServiceController::class, 'update']);
            Route::delete('collaboration-services/{service_id}', [SmeCollaborationServiceController::class, 'destroy']);

            Route::get('authored-services',                [SmeAuthoredServiceController::class, 'index']);
            Route::post('authored-services',               [SmeAuthoredServiceController::class, 'store']);
            Route::put('authored-services/{service_id}',   [SmeAuthoredServiceController::class, 'update']);
            Route::delete('authored-services/{service_id}', [SmeAuthoredServiceController::class, 'destroy']);

            Route::get('enhanced-services',                [SmeEnhancedServiceController::class, 'index']);
            Route::post('enhanced-services',               [SmeEnhancedServiceController::class, 'store']);
            Route::put('enhanced-services/{service_id}',   [SmeEnhancedServiceController::class, 'update']);
            Route::delete('enhanced-services/{service_id}', [SmeEnhancedServiceController::class, 'destroy']);
        });

        // Services — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('services')->group(function () {
            Route::get('/', [AdminServiceController::class, 'index']);
            Route::get('/{id}', [AdminServiceController::class, 'show']);
            Route::post('/', [AdminServiceController::class, 'store']);
            Route::patch('/{id}', [AdminServiceController::class, 'update']);
            Route::delete('/{id}', [AdminServiceController::class, 'destroy']);
        });

        // Resources — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('resources')->group(function () {
            Route::get('/',                          [AdminResourceController::class, 'index']);
            Route::post('/',                         [AdminResourceController::class, 'store']);
            Route::get('/clients',                   [AdminResourceController::class, 'listClients']);
            Route::get('/{id}',                      [AdminResourceController::class, 'show']);
            Route::patch('/{id}',                    [AdminResourceController::class, 'update']);
            Route::delete('/{id}',                   [AdminResourceController::class, 'destroy']);
            Route::post('/{id}/files',               [AdminResourceFileController::class, 'store']);
            Route::delete('/{id}/files/{file_id}',   [AdminResourceFileController::class, 'destroy']);
        });

        // News & Promos — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('news')->group(function () {
            Route::post('upload', [AdminNewsController::class, 'uploadImage']);
            Route::get('/', [AdminNewsController::class, 'index']);
            Route::post('/', [AdminNewsController::class, 'store']);
            Route::get('/{id}', [AdminNewsController::class, 'show']);
            Route::patch('/{id}', [AdminNewsController::class, 'update']);
            Route::delete('/{id}', [AdminNewsController::class, 'destroy']);
        });

        // Coupons — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('coupons')->group(function () {
            Route::get('/', [AdminCouponController::class, 'index']);
            Route::post('/', [AdminCouponController::class, 'store']);
            Route::get('/{id}/usages', [AdminCouponController::class, 'usages']);
            Route::get('/{id}/gift-card-claims', [AdminCouponController::class, 'giftCardClaims']);
            Route::get('/{id}', [AdminCouponController::class, 'show']);
            Route::patch('/{id}/status', [AdminCouponController::class, 'updateStatus']);
            Route::patch('/{id}', [AdminCouponController::class, 'update']);
            Route::delete('/{id}', [AdminCouponController::class, 'destroy']);
        });

        // Promo gift card requests (money back coupons such as HAPPYHOLIDAYS)
        Route::middleware('role:super_admin,admin,staff')->prefix('gift-card-claims')->group(function () {
            Route::get('/', [AdminGiftCardRewardClaimController::class, 'index']);
            Route::patch('/{id}/fulfillment', [AdminGiftCardRewardClaimController::class, 'updateFulfillment']);
        });

        // Admin Teams — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('teams')->group(function () {
            Route::get('/',                          [AdminTeamController::class, 'index']);
            Route::post('/',                         [AdminTeamController::class, 'store']);
            Route::get('/for-select',                [AdminTeamController::class, 'forSelect']);
            Route::get('/{id}',                      [AdminTeamController::class, 'show']);
            Route::patch('/{id}',                    [AdminTeamController::class, 'update']);
            Route::delete('/{id}',                   [AdminTeamController::class, 'destroy']);
            Route::post('/{id}/members',             [AdminTeamController::class, 'addMember']);
            Route::delete('/{id}/members/{user_id}', [AdminTeamController::class, 'removeMember']);
            Route::patch('/{id}/members/{user_id}',  [AdminTeamController::class, 'updateMemberRole']);
        });

        // Support Tickets — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('support-tickets')->group(function () {
            Route::get('/',                                  [AdminSupportTicketController::class, 'index']);
            Route::get('/stats',                             [AdminSupportTicketController::class, 'stats']);
            Route::get('/admin-users',                       [AdminSupportTicketController::class, 'adminUsersForSelect']);
            Route::get('/{support_ticket}',                  [AdminSupportTicketController::class, 'show']);
            Route::patch('/{support_ticket}',                [AdminSupportTicketController::class, 'update']);
            Route::post('/{support_ticket}/messages',        [AdminSupportTicketController::class, 'storeMessage']);
        });

        // Transactions — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('transactions')->group(function () {
            Route::get('/',     [AdminTransactionController::class, 'index']);
            Route::get('/{id}', [AdminTransactionController::class, 'show']);
        });

        // Discounts — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('discounts')->group(function () {
            Route::get('/', [AdminDiscountController::class, 'index']);
            Route::post('/', [AdminDiscountController::class, 'store']);
            Route::get('/{id}', [AdminDiscountController::class, 'show']);
            Route::patch('/{id}', [AdminDiscountController::class, 'update']);
            Route::delete('/{id}', [AdminDiscountController::class, 'destroy']);
        });

        // Content Brief Tiers — read (super_admin, admin, staff) / write (super_admin, admin)
        Route::middleware('role:super_admin,admin,staff')->prefix('content-brief-tiers')->group(function () {
            Route::get('/',     [AdminContentBriefTierController::class, 'index']);
            Route::get('/{id}', [AdminContentBriefTierController::class, 'show']);
        });
        Route::middleware('role:super_admin,admin')->prefix('content-brief-tiers')->group(function () {
            Route::post('/',       [AdminContentBriefTierController::class, 'store']);
            Route::patch('/{id}',  [AdminContentBriefTierController::class, 'update']);
            Route::delete('/{id}', [AdminContentBriefTierController::class, 'destroy']);
        });

        // Content Brief Orders — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('content-briefs')->group(function () {
            Route::patch('orders/{order_id}', [AdminContentBriefOrderController::class, 'updateStatus']);
        });

        // Content Optimization Tiers — read (super_admin, admin, staff) / write (super_admin, admin)
        Route::middleware('role:super_admin,admin,staff')->prefix('content-optimization-tiers')->group(function () {
            Route::get('/',     [AdminContentOptimizationTierController::class, 'index']);
            Route::get('/{id}', [AdminContentOptimizationTierController::class, 'show']);
        });
        Route::middleware('role:super_admin,admin')->prefix('content-optimization-tiers')->group(function () {
            Route::post('/',       [AdminContentOptimizationTierController::class, 'store']);
            Route::patch('/{id}',  [AdminContentOptimizationTierController::class, 'update']);
            Route::delete('/{id}', [AdminContentOptimizationTierController::class, 'destroy']);
        });

        // Content Optimization Orders — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('content-optimization')->group(function () {
            Route::get('orders',                          [AdminContentOptimizationOrderController::class, 'index']);
            Route::get('orders/{order_id}',               [AdminContentOptimizationOrderController::class, 'show']);
            Route::patch('orders/{order_id}',             [AdminContentOptimizationOrderController::class, 'updateStatus']);
            Route::patch('orders/{order_id}/status',      [AdminContentOptimizationOrderController::class, 'updateStatus']);
        });

        // New Content Tiers — read (super_admin, admin, staff) / write (super_admin, admin)
        Route::middleware('role:super_admin,admin,staff')->prefix('new-content-tiers')->group(function () {
            Route::get('/',     [AdminNewContentTierController::class, 'index']);
            Route::get('/{id}', [AdminNewContentTierController::class, 'show']);
        });
        Route::middleware('role:super_admin,admin')->prefix('new-content-tiers')->group(function () {
            Route::post('/',       [AdminNewContentTierController::class, 'store']);
            Route::patch('/{id}',  [AdminNewContentTierController::class, 'update']);
            Route::delete('/{id}', [AdminNewContentTierController::class, 'destroy']);
        });

        // New Content Orders — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('new-content')->group(function () {
            Route::get('orders',                                                            [AdminNewContentOrderController::class,     'index']);
            Route::get('orders/{order_id}',                                                [AdminNewContentOrderController::class,     'show']);
            Route::patch('orders/{order_id}',                                              [AdminNewContentOrderController::class,     'updateStatus']);
            Route::patch('orders/{order_id}/status',                                       [AdminNewContentOrderController::class,     'updateStatus']);
            Route::patch('orders/{order_id}/intake-rows/{row_id}',                        [AdminNewContentIntakeRowController::class, 'update']);
            Route::delete('orders/{order_id}/intake-rows/{row_id}',                       [AdminNewContentIntakeRowController::class, 'destroy']);
            Route::post('orders/{order_id}/items/{item_id}/intake-rows',                  [AdminNewContentIntakeRowController::class, 'store']);
        });

        // Content Refresh Tiers — read (super_admin, admin, staff) / write (super_admin, admin)
        Route::middleware('role:super_admin,admin,staff')->prefix('content-refresh-tiers')->group(function () {
            Route::get('/', [AdminContentRefreshTierController::class, 'index']);
        });
        Route::middleware('role:super_admin,admin')->prefix('content-refresh-tiers')->group(function () {
            Route::post('/',      [AdminContentRefreshTierController::class, 'store']);
            Route::patch('/{id}', [AdminContentRefreshTierController::class, 'update']);
            Route::delete('/{id}', [AdminContentRefreshTierController::class, 'destroy']);
        });

        // DR Tiers — read (super_admin, admin, staff) / write (super_admin, admin)
        Route::middleware('role:super_admin,admin,staff')->prefix('dr-tiers')->group(function () {
            Route::get('/',     [AdminLinkBuildingTierController::class, 'index']);
            Route::get('/{id}', [AdminLinkBuildingTierController::class, 'show']);
        });
        Route::middleware('role:super_admin,admin')->prefix('dr-tiers')->group(function () {
            Route::post('/',       [AdminLinkBuildingTierController::class, 'store']);
            Route::patch('/{id}',  [AdminLinkBuildingTierController::class, 'update']);
            Route::delete('/{id}', [AdminLinkBuildingTierController::class, 'destroy']);
        });

        // Dashboard — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('dashboard')->group(function () {
            Route::get('/summary',       [AdminDashboardController::class, 'summary']);
            Route::get('/team-capacity', [AdminDashboardController::class, 'teamCapacity']);
            Route::get('/team-health',   [AdminDashboardController::class, 'teamHealth']);
        });

        // Backlink Orders — super_admin, admin, staff
        // Note: search and export are registered before the generic POST store to avoid route shadowing.
        Route::middleware('role:super_admin,admin,staff')->group(function () {
            Route::post('/backlink-orders/search',     [AdminBacklinkOrderController::class, 'search']);
            Route::post('/backlink-orders/export',     [AdminBacklinkOrderController::class, 'export']);
            Route::post('/backlink-orders',            [AdminBacklinkOrderController::class, 'store']);
            Route::put('/backlink-orders/{id}',        [AdminBacklinkOrderController::class, 'update']);
            Route::delete('/backlink-orders/{id}',     [AdminBacklinkOrderController::class, 'destroy']);
        });

        // Link Building Orders Dashboard — super_admin, admin, staff
        // Note: named sub-routes are registered before the generic POST store to avoid route shadowing.
        Route::middleware('role:super_admin,admin,staff')->group(function () {
            Route::get('/link-building-orders/assignable-users',         [LinkBuildingOrdersDashboardController::class, 'assignableUsers']);
            Route::get('/link-building-orders/assignable-clients',       [LinkBuildingOrdersDashboardController::class, 'assignableClients']);
            Route::get('/link-building-orders/pen-names',                [LinkBuildingOrdersDashboardController::class, 'penNames']);
            Route::get('/link-building-orders/article-doc-title',        [LinkBuildingArticleDocController::class, 'title'])->middleware('throttle:120,1');
            Route::get('/link-building-orders/needs-approval-count',     [LinkBuildingOrdersDashboardController::class, 'needsApprovalCount']);
            Route::post('/link-building-orders/status-counts',           [LinkBuildingOrdersDashboardController::class, 'statusCounts']);
            Route::post('/link-building-orders/search',                  [LinkBuildingOrdersDashboardController::class, 'search']);
            Route::post('/link-building-orders/find-pages',              [LinkBuildingOrdersDashboardController::class, 'findPages']);
            Route::post('/link-building-orders/rows',                    [LinkBuildingOrdersDashboardController::class, 'rows']);
            Route::post('/link-building-orders/export',                  [LinkBuildingOrdersDashboardController::class, 'export']);
            Route::post('/link-building-orders/batch-update',            [LinkBuildingOrdersDashboardController::class, 'batchUpdate']);
            Route::post('/link-building-orders/batch-update-cells',      [LinkBuildingOrdersDashboardController::class, 'batchUpdateCells']);
            Route::post('/link-building-orders/column-values',           [LinkBuildingOrdersDashboardController::class, 'columnValues']);
            Route::post('/link-building-orders/filter-values',           [LinkBuildingOrdersDashboardController::class, 'filterValues']);
            Route::post('/link-building-orders/quick-filter-values',     [LinkBuildingOrdersDashboardController::class, 'quickFilterValues']);
            Route::post('/link-building-orders/import',                  [LinkBuildingOrdersDashboardController::class, 'import']);
            Route::post('/link-building-orders/metrics-import',          [LinkBuildingOrdersDashboardController::class, 'metricsImport']);
            Route::get('/link-building-orders/import-status/{import_id}',[LinkBuildingOrdersDashboardController::class, 'importStatus']);
            Route::post('/link-building-orders/partnership-metrics-import',      [LinkBuildingPartnerMetricsController::class, 'import']);
            Route::get('/link-building-orders/partnership-metrics/summary',      [LinkBuildingPartnerMetricsController::class, 'summary']);
            Route::post('/link-building-orders/resolve-assignments',     [LinkBuildingOrdersDashboardController::class, 'resolveAssignments']);
            Route::get('/link-building-orders/history',                       [LinkBuildingOrderHistoryController::class, 'index']);
            Route::get('/link-building-orders/history/batches/{batch_id}',    [LinkBuildingOrderHistoryController::class, 'batch']);
            Route::post('/link-building-orders/history/restore',              [LinkBuildingOrderHistoryController::class, 'restore']);
            Route::get('/link-building-orders/history/restores/{restore_id}', [LinkBuildingOrderHistoryController::class, 'restoreStatus']);
            Route::get('/link-building-orders/{id}/history',                  [LinkBuildingOrderHistoryController::class, 'placement']);
            Route::get('/link-building-orders/saved-filters',            [LinkBuildingOrderSavedFilterController::class, 'index']);
            Route::post('/link-building-orders/saved-filters',           [LinkBuildingOrderSavedFilterController::class, 'store']);
            Route::put('/link-building-orders/saved-filters/{id}',       [LinkBuildingOrderSavedFilterController::class, 'update']);
            Route::delete('/link-building-orders/saved-filters/{id}',    [LinkBuildingOrderSavedFilterController::class, 'destroy']);
            Route::get('/link-building-orders/filter-preference',        [LinkBuildingOrderFilterPreferenceController::class, 'show']);
            Route::put('/link-building-orders/filter-preference',        [LinkBuildingOrderFilterPreferenceController::class, 'update']);
            Route::get('/link-building-orders/sheet-formulas',                   [LinkBuildingOrderSheetFormulaController::class, 'index']);
            Route::post('/link-building-orders/sheet-formulas/columns',          [LinkBuildingOrderSheetFormulaController::class, 'storeColumn']);
            Route::put('/link-building-orders/sheet-formulas/columns/{id}',      [LinkBuildingOrderSheetFormulaController::class, 'updateColumn'])->whereNumber('id');
            Route::delete('/link-building-orders/sheet-formulas/columns/{id}',   [LinkBuildingOrderSheetFormulaController::class, 'destroyColumn'])->whereNumber('id');
            Route::put('/link-building-orders/sheet-formulas/summary',           [LinkBuildingOrderSheetFormulaController::class, 'updateSummary']);
            Route::post('/link-building-orders',                         [LinkBuildingOrdersDashboardController::class, 'store']);
            Route::put('/link-building-orders/{id}',                     [LinkBuildingOrdersDashboardController::class, 'update']);
            Route::delete('/link-building-orders/{id}',                  [LinkBuildingOrdersDashboardController::class, 'destroy']);
            Route::delete('/link-building-orders',                       [LinkBuildingOrdersDashboardController::class, 'clearAll']);
        });

        // News Placements — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->group(function () {
            Route::get('/news-placements',         [AdminNewsPlacementController::class, 'index']);
            Route::post('/news-placements',        [AdminNewsPlacementController::class, 'store']);
            Route::put('/news-placements/{id}',    [AdminNewsPlacementController::class, 'update']);
            Route::delete('/news-placements/{id}', [AdminNewsPlacementController::class, 'destroy']);
        });

        // Impersonation — super_admin and admin only
        Route::middleware('role:super_admin,admin')->group(function () {
            Route::post('users/{user_id}/impersonate', [ImpersonationController::class, 'impersonate']);
        });

        // Impersonation stop — any authenticated user (called while holding the client JWT)
        Route::post('impersonation/stop', [ImpersonationController::class, 'stop']);

        // Client management — super_admin, admin only
        Route::middleware('role:super_admin,admin')->group(function () {
            Route::post('clients', [AdminClientController::class, 'store']);
            Route::get('clients/pending-count', [AdminClientController::class, 'getPendingClientsCount']);
            Route::post('clients/bulk-welcome-email', [AdminClientController::class, 'startBulkWelcomeEmail']);
            Route::get('clients/bulk-email-batch/{batch_id}', [AdminClientController::class, 'getBulkEmailBatchStatus']);
            Route::post('clients/bulk-email-batch/{batch_id}/stop', [AdminClientController::class, 'stopBulkEmailBatch']);
            Route::post('clients/send-test-welcome-email', [AdminClientController::class, 'sendTestWelcomeEmail']);
            Route::post('clients/{user_id}/resend-welcome-email', [AdminClientController::class, 'resendWelcomeEmail']);

            // Client invitations
            Route::get('client-invitations', [AdminClientInvitationController::class, 'index']);
            Route::post('client-invitations', [AdminClientInvitationController::class, 'store']);
            Route::post('client-invitations/{id}/resend', [AdminClientInvitationController::class, 'resend']);
            Route::delete('client-invitations/{id}', [AdminClientInvitationController::class, 'destroy']);
        });

        // Credits management — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->prefix('credits')->group(function () {
            Route::get('/stats',        [AdminCreditStatsController::class,       'index']);
            Route::get('/users',        [AdminCreditUserSearchController::class,  'index']);
            Route::post('/assign',      [AdminCreditAssignController::class,      'assign']);
            Route::get('/transactions', [AdminCreditTransactionController::class, 'index']);
            Route::get('/purchases',    [AdminCreditPurchaseController::class,    'index']);
        });

        // Email notification settings — GET: super_admin, admin, staff | PUT: super_admin, admin
        Route::middleware('role:super_admin,admin,staff')->get(
            'email-notification-settings',
            [EmailNotificationSettingController::class, 'index']
        );
        Route::middleware('role:super_admin,admin')->put(
            'email-notification-settings',
            [EmailNotificationSettingController::class, 'update']
        );

        // Email delivery policy, every outgoing email is checked against these
        // settings before it is sent. Viewing: super_admin, admin, staff.
        // Global email type toggles: super_admin, admin. Personal preferences:
        // super_admin and admin manage anyone, staff only manage their own
        // (enforced in UpdateUserEmailPreferenceRequest).
        Route::middleware('role:super_admin,admin,staff')->group(function () {
            Route::get('email-type-settings', [EmailTypeSettingController::class, 'index']);
            Route::get('email-type-settings/suppression-logs', [EmailTypeSettingController::class, 'suppressionLogs']);
            Route::get('user-email-preferences', [UserEmailPreferenceController::class, 'index']);
            Route::put('user-email-preferences/{user_id}', [UserEmailPreferenceController::class, 'update'])->whereNumber('user_id');
        });
        Route::middleware('role:super_admin,admin')->put(
            'email-type-settings',
            [EmailTypeSettingController::class, 'update']
        );

        // Email interceptor — mirrors outgoing admin/client emails to configured
        // addresses for auditing. Restricted to super_admin/admin only (no staff),
        // since it exposes where every automated email in the system is copied to.
        Route::middleware('role:super_admin,admin')->group(function () {
            Route::get('email-intercept-settings', [EmailInterceptSettingController::class, 'index']);
            Route::put('email-intercept-settings', [EmailInterceptSettingController::class, 'update']);
            Route::get('email-intercept-settings/logs', [EmailInterceptSettingController::class, 'logs']);
        });

        // Order comments — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->group(function () {
            // Session-based (multi-product purchase)
            Route::get('order-sessions/{session_id}/comments',  [AdminOrderSessionCommentController::class, 'index']);
            Route::post('order-sessions/{session_id}/comments', [AdminOrderSessionCommentController::class, 'store']);

            // Order-based (standalone order, no session)
            Route::get('orders/{order_id}/comments',  [AdminOrderBasedCommentController::class, 'index']);
            Route::post('orders/{order_id}/comments', [AdminOrderBasedCommentController::class, 'store']);

            // Comment-level operations (edit / delete)
            Route::patch('order-comments/{comment}',  [AdminOrderCommentController::class, 'update']);
            Route::delete('order-comments/{comment}', [AdminOrderCommentController::class, 'destroy']);
        });

        // Staff portal — super_admin, admin, staff
        Route::middleware('role:super_admin,admin,staff')->group(function () {
            Route::get('users', [AdminUserController::class, 'index']);
            Route::get('users/{user_id}', [AdminUserController::class, 'show']);
            Route::get('users/{user_id}/orders', [AdminUserController::class, 'orders']);

            // User meta update, ban / unban — super_admin and admin only
            Route::middleware('role:super_admin,admin')->group(function () {
                Route::patch('users/{user_id}',        [AdminUserController::class, 'update']);
                Route::patch('users/{user_id}/ban',    [AdminUserController::class, 'ban']);
                Route::patch('users/{user_id}/unban',  [AdminUserController::class, 'unban']);
            });
            Route::get('organizations', [AdminOrganizationController::class, 'index']);
            Route::get('organizations/{id}', [AdminOrganizationController::class, 'show']);
            Route::put('organizations/{id}', [AdminOrganizationController::class, 'update']);
            Route::post('organizations/{id}/assets', [AdminOrganizationController::class, 'uploadAsset']);
            Route::get('orders',              [AdminOrderController::class, 'index']);
            Route::get('orders/{order_id}',   [AdminOrderController::class, 'show']);
            Route::get('orders/{order_id}/original', [AdminOriginalOrderController::class, 'show']);
            Route::get('invoices', [AdminInvoiceController::class, 'index']);
            Route::post('invoices', [AdminInvoiceController::class, 'store']);
            Route::get('invoices/{invoice_id}/history', [AdminInvoiceController::class, 'history']);
            Route::get('invoices/{invoice_id}/share-links', [AdminInvoiceShareLinkController::class, 'show']);
            Route::patch('invoices/{invoice_id}/share-links', [AdminInvoiceShareLinkController::class, 'update']);
            Route::post('invoices/{invoice_id}/mark-paid', [AdminInvoiceController::class, 'markPaid']);
            Route::get('invoices/{invoice_id}/payment-profiles', [AdminInvoiceController::class, 'paymentProfiles']);
            Route::post('invoices/{invoice_id}/charge-card', [AdminInvoiceController::class, 'chargeCard']);
            Route::post('invoices/{invoice_id}/mark-unpaid', [AdminInvoiceController::class, 'markUnpaid']);
            Route::post('invoices/{invoice_id}/mark-overdue', [AdminInvoiceController::class, 'markOverdue']);
            Route::post('invoices/{invoice_id}/refund', [AdminInvoiceController::class, 'refundInvoice']);
            Route::post('invoices/{invoice_id}/partial-refund', [AdminInvoiceController::class, 'partialRefundInvoice']);
            Route::patch('invoices/{invoice_id}/payment-intent', [AdminInvoiceController::class, 'setPaymentIntent']);
            Route::post('invoices/{invoice_id}/void', [AdminInvoiceController::class, 'voidInvoice']);
            Route::post('invoices/{invoice_id}/duplicate', [AdminInvoiceController::class, 'duplicate']);
            Route::post('invoices/{invoice_id}/send-reminder', [AdminInvoiceController::class, 'sendReminder']);
            Route::patch('invoices/{invoice_id}/billing', [AdminInvoiceController::class, 'updateBilling']);
            Route::patch('invoices/{invoice_id}', [AdminInvoiceController::class, 'update']);
            Route::get('invoices/{invoice_id}', [AdminInvoiceController::class, 'show']);
            Route::delete('invoices/{invoice_id}', [AdminInvoiceController::class, 'destroy']);
            Route::get('invitations', [AdminInvitationController::class, 'index']);

            // Order tracking — list updates, create update
            Route::get('orders/{order_id}/updates', [AdminOrderUpdateController::class, 'index']);
            Route::post('orders/{order_id}/updates', [AdminOrderUpdateController::class, 'store']);

            // Order status — direct update without creating a tracking entry
            Route::patch('orders/{order}/status', [AdminOrderController::class, 'updateStatus']);

            // Deferred intake details — admin fills keyword/target/content details
            // on the client's behalf, transitioning the order out of pending_details.
            Route::put('orders/{order_id}/link-building-details',        [AdminOrderDetailsController::class, 'linkBuilding']);
            Route::put('orders/{order_id}/new-content-details',          [AdminOrderDetailsController::class, 'newContent']);
            Route::put('orders/{order_id}/content-optimization-details', [AdminOrderDetailsController::class, 'contentOptimization']);
            Route::put('orders/{order_id}/content-brief-details',        [AdminOrderDetailsController::class, 'contentBrief']);

            // Order reports
            Route::get('orders/{order}/report',          [AdminOrderReportController::class, 'show']);
            Route::post('orders/{order}/report/send',    [AdminOrderReportController::class, 'send']);
            Route::post('orders/{order}/report/import',  [AdminOrderReportController::class, 'importItems']);

            // Report tables
            Route::post('orders/{order}/report/tables',                [AdminReportTableController::class, 'store']);
            Route::patch('orders/{order}/report/tables/{table}',       [AdminReportTableController::class, 'update']);
            Route::delete('orders/{order}/report/tables/{table}',      [AdminReportTableController::class, 'destroy']);

            // Report rows
            Route::post('orders/{order}/report/tables/{table}/rows',                [AdminReportRowController::class, 'store']);
            Route::patch('orders/{order}/report/tables/{table}/rows/{row}',         [AdminReportRowController::class, 'update']);
            Route::delete('orders/{order}/report/tables/{table}/rows/{row}',        [AdminReportRowController::class, 'destroy']);

            // Invitation management — super_admin and admin only
            Route::middleware('role:super_admin,admin')->group(function () {
                Route::post('invitations', [AdminInvitationController::class, 'store']);
                Route::delete('invitations/{id}', [AdminInvitationController::class, 'destroy']);

                // Order update delete — super_admin and admin only
                Route::delete('orders/{order_id}/updates/{update_id}', [AdminOrderUpdateController::class, 'destroy']);

                // Order delete — super_admin and admin only
                Route::delete('orders/{order_id}', [AdminOrderController::class, 'destroy']);
            });
        });
    });

    // ── Client routes ──────────────────────────────────────────────────────────

    // Organizations
    Route::prefix('organizations')->group(function () {
        Route::get('/', [OrganizationController::class, 'index']);
        Route::get('/{organization}', [OrganizationController::class, 'show']);

        Route::middleware('role:super_admin')->group(function () {
            Route::post('/', [OrganizationController::class, 'store']);
            Route::delete('/{organization}', [OrganizationController::class, 'destroy']);
        });

        Route::middleware('role:super_admin,owner')->group(function () {
            Route::put('/{organization}', [OrganizationController::class, 'update']);
        });
    });

    // Teams
    Route::prefix('teams')->group(function () {
        Route::get('/', [TeamController::class, 'index']);
        Route::post('/', [TeamController::class, 'store']);
        Route::get('/{team}', [TeamController::class, 'show']);
        Route::put('/{team}', [TeamController::class, 'update']);
        Route::delete('/{team}', [TeamController::class, 'destroy']);

        // Team members
        Route::get('/{team}/members', [TeamMemberController::class, 'index']);
        Route::put('/{team}/members/{user}', [TeamMemberController::class, 'update']);
        Route::delete('/{team}/members/{user}', [TeamMemberController::class, 'destroy']);
        Route::post('/{team}/leave', [TeamMemberController::class, 'leave']);

        // Team invitations
        Route::get('/{team}/invitations', [TeamInvitationController::class, 'index']);
        Route::post('/{team}/invitations', [TeamInvitationController::class, 'store']);
        Route::delete('/{team}/invitations/{invitation}', [TeamInvitationController::class, 'cancel']);
        Route::post('/{team}/invitations/{invitation}/resend', [TeamInvitationController::class, 'resend']);
    });

    // Team invitation accept/decline (token-based)
    Route::post('/invitations/{token}/accept', [TeamInvitationController::class, 'accept']);
    Route::post('/invitations/{token}/decline', [TeamInvitationController::class, 'decline']);

    // User's pending team invitations
    Route::get('/my-invitations', [TeamInvitationController::class, 'myInvitations']);

    // Scheduled calls
    Route::prefix('scheduled-calls')->group(function () {
        Route::get('/', [ScheduledCallController::class, 'index']);
        Route::post('/', [ScheduledCallController::class, 'store']);

        // Appointments — registered before /{scheduled_call} wildcard to prevent capture
        Route::prefix('appointments')->group(function () {
            Route::get('stats',                        [ScheduledCallAppointmentController::class, 'stats']);
            Route::get('/',                            [ScheduledCallAppointmentController::class, 'index']);
            Route::post('/',                           [ScheduledCallAppointmentController::class, 'store']);
            Route::get('/{id}',                        [ScheduledCallAppointmentController::class, 'show']);
            Route::patch('/{id}/cancel',               [ScheduledCallAppointmentController::class, 'cancel']);
            Route::post('/{id}/reschedule-request',    [ScheduledCallAppointmentController::class, 'rescheduleRequest']);
        });

        Route::get('/{scheduled_call}', [ScheduledCallController::class, 'show']);
        Route::put('/{scheduled_call}', [ScheduledCallController::class, 'update']);
        Route::delete('/{scheduled_call}', [ScheduledCallController::class, 'destroy']);
    });

    // Support tickets
    Route::prefix('support-tickets')->group(function () {
        Route::get('/', [SupportTicketController::class, 'index']);
        Route::post('/', [SupportTicketController::class, 'store']);
        Route::get('/{support_ticket}', [SupportTicketController::class, 'show']);
        Route::patch('/{support_ticket}', [SupportTicketController::class, 'update']);
        Route::post('/{support_ticket}/messages', [SupportTicketController::class, 'storeMessage']);
    });

    // Notifications
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::post('/', [NotificationController::class, 'store']);
        Route::get('/unread-count', [NotificationController::class, 'unreadCount']);
        Route::patch('/read-all', [NotificationController::class, 'markAllAsRead']);
        Route::patch('/{notification}/read', [NotificationController::class, 'markAsRead']);
        Route::patch('/{notification}/archive', [NotificationController::class, 'archive']);
        Route::patch('/{notification}/unarchive', [NotificationController::class, 'unarchive']);
        Route::patch('/{notification}/snooze', [NotificationController::class, 'snooze']);
    });

    // Notification preferences
    Route::prefix('notification-preferences')->group(function () {
        Route::get('/', [NotificationPreferenceController::class, 'show']);
        Route::put('/', [NotificationPreferenceController::class, 'update']);
    });

    // Credits
    Route::middleware('role:client')->prefix('credits')->group(function () {
        Route::get('/balance',          [CreditBalanceController::class,        'show']);
        Route::get('/balance-summary',  [CreditBalanceSummaryController::class, 'show']);
        Route::get('/transactions',     [CreditTransactionController::class,    'index']);
        Route::post('/pay',             [CreditPayController::class,            'pay']);
        Route::post('/apply-discount',  [CreditApplyDiscountController::class,  'apply']);

        // Buy Credits feature
        Route::get('/packages',         [CreditPackagesController::class,       'index']);
        Route::post('/purchase',        [CreditPurchaseController::class,       'purchase']);
        Route::get('/purchases',        [CreditPurchaseHistoryController::class, 'index']);
    });

    // Stripe
    Route::prefix('stripe')->group(function () {
        Route::post('/create-payment-intent', [StripeController::class, 'createPaymentIntent']);
        Route::post('/setup-intent',          [StripeController::class, 'setupIntent']);
        Route::post('/customer',              [StripeController::class, 'resolveCustomer']);
    });

    // Coupon validation
    Route::post('/coupons/validate', [CouponValidationController::class, 'validate']);

    // Promo gift card rewards (money back coupons such as HAPPYHOLIDAYS)
    Route::get('/gift-card-rewards/lookup', [GiftCardRewardController::class, 'lookup']);
    Route::put('/gift-card-rewards/{id}', [GiftCardRewardController::class, 'submit'])->middleware('throttle:20,1');

    // Active discounts — available to all authenticated users
    Route::get('/discounts/active', [ClientDiscountController::class, 'active']);

    // Resources
    Route::get('/resources', [ResourceController::class, 'index']);
    Route::get('/resources/{id}', [ResourceController::class, 'show']);

    // DR Tiers catalog
    Route::get('/dr-tiers', [LinkBuildingTierController::class, 'index']);

    // New Content Tiers catalog
    Route::get('/new-content-tiers', [NewContentTierController::class, 'index']);

    // New Content orders
    Route::prefix('new-content')->group(function () {
        Route::get('/orders',                    [NewContentOrderController::class,       'index']);
        Route::post('/orders',                   [NewContentOrderController::class,       'store']);
        Route::get('/orders/{order_id}',         [NewContentOrderController::class,       'show']);
        Route::get('/orders/{order_id}/updates', [NewContentOrderUpdateController::class, 'index']);
        Route::get('/orders/{order_id}/report',  [NewContentOrderReportController::class, 'show']);
        Route::put('/orders/{order_id}/details', [ClientOrderDetailsController::class,     'newContent']);
    });

    // Content Brief Tiers catalog
    Route::get('/content-brief-tiers', [ContentBriefTierController::class, 'index']);

    // Content Brief orders
    Route::prefix('content-briefs')->group(function () {
        Route::get('/orders',                    [ContentBriefOrderController::class,       'index']);
        Route::post('/orders',                   [ContentBriefOrderController::class,       'store']);
        Route::get('/orders/{order_id}',         [ContentBriefOrderController::class,       'show']);
        Route::get('/orders/{order_id}/updates', [ContentBriefOrderUpdateController::class, 'index']);
        Route::get('/orders/{order_id}/report',  [ContentBriefOrderReportController::class, 'show']);
        Route::put('/orders/{order_id}/details', [ClientOrderDetailsController::class,       'contentBrief']);
    });

    // Content Optimization Tiers catalog
    Route::get('/content-optimization-tiers', [ContentOptimizationTierController::class, 'index']);

    // Content Optimization orders
    Route::prefix('content-optimization')->group(function () {
        Route::get('/orders',                    [ContentOptimizationOrderController::class,       'index']);
        Route::post('/orders',                   [ContentOptimizationOrderController::class,       'store']);
        Route::get('/orders/{order_id}',         [ContentOptimizationOrderController::class,       'show']);
        Route::get('/orders/{order_id}/updates', [ContentOptimizationOrderUpdateController::class, 'index']);
        Route::get('/orders/{order_id}/report',  [ContentOptimizationOrderReportController::class, 'show']);
        Route::put('/orders/{order_id}/details', [ClientOrderDetailsController::class,              'contentOptimization']);
    });

    // Content Refresh Tiers catalog
    Route::get('/content-refresh-tiers', [ContentRefreshTierController::class, 'index']);

    // Unified cart
    Route::prefix('cart')->group(function () {
        Route::get('/',                  [UnifiedCartController::class,  'show']);
        Route::put('/',                  [UnifiedCartController::class,  'upsert']);
        Route::delete('/',               [UnifiedCartController::class,  'destroy']);
        Route::post('/checkout',         [UnifiedCartController::class,  'checkout']);
        Route::post('/checkout/deferred', [DeferredCartController::class, 'checkout']);
    });

    // Link building cart
    Route::prefix('link-building')->group(function () {
        Route::get('/cart',    [CartController::class, 'show']);
        Route::put('/cart',    [CartController::class, 'upsert']);
        Route::delete('/cart', [CartController::class, 'destroy']);
    });

    // Link building orders
    Route::prefix('link-building')->group(function () {
        Route::get('/orders', [LinkBuildingOrderController::class, 'index']);
        Route::post('/orders', [LinkBuildingOrderController::class, 'store']);
        Route::get('/orders/{id}', [LinkBuildingOrderController::class, 'show']);
        Route::get('/orders/{order_id}/updates', [ClientOrderUpdateController::class, 'index']);
        Route::get('/orders/{order_id}/report', [ClientOrderReportController::class, 'show']);
        Route::put('/orders/{order_id}/details', [ClientOrderDetailsController::class, 'linkBuilding']);
        Route::get('/deliverables', [LinkBuildingDeliverableController::class, 'index']);
        Route::get('/order-placements', [LinkBuildingOrderPlacementsController::class, 'index']);
        Route::get('/order-placements/export', [LinkBuildingOrderPlacementsController::class, 'export']);
        Route::post('/order-placements/export', [LinkBuildingOrderPlacementsController::class, 'exportPost']);
        Route::get('/order-placements/{id}', [LinkBuildingOrderPlacementsController::class, 'show']);
    });

    // Invoices
    Route::prefix('invoices')->group(function () {
        Route::get('/', [InvoiceController::class, 'index']);
        Route::post('/', [InvoiceController::class, 'store']);
        Route::get('/{unique_id}', [InvoiceController::class, 'show']);
        Route::post('/{unique_id}/send-notification', [InvoiceController::class, 'sendNotification']);
    });

    // Payment profiles
    Route::prefix('payment-profiles')->group(function () {
        Route::get('/',               [PaymentProfileController::class, 'index']);
        Route::post('/',              [PaymentProfileController::class, 'store']);
        Route::delete('/{id}',        [PaymentProfileController::class, 'destroy']);
        Route::patch('/{id}/default', [PaymentProfileController::class, 'setDefault']);
    });

    // Profile — available to all authenticated users (admin, staff, client)
    Route::prefix('profile')->group(function () {
        Route::get('/',        [ProfileController::class,      'show']);
        Route::put('/',        [ProfileController::class,      'update']);
        Route::patch('/',      [ProfileController::class,      'partialUpdate']);
        Route::post('/photo',  [ProfilePhotoController::class, 'store']);
        Route::delete('/photo', [ProfilePhotoController::class, 'destroy']);
        Route::put('/password', [PasswordController::class,     'update']);
    });

    // Premium Mentions
    Route::prefix('premium-mentions')->group(function () {
        Route::get('plans', [PremiumMentionsPlanController::class, 'index']);
        Route::post('orders', [PremiumMentionsOrderController::class, 'store']);
        Route::post('appointments', [PremiumMentionsAppointmentController::class, 'store']);
        Route::get('appointments/{id}', [PremiumMentionsAppointmentController::class, 'show']);
    });

    // SEO Packages
    Route::prefix('seo-packages')->group(function () {
        Route::get('/',                           [SeoPackageController::class,             'index']);
        Route::get('comparison',                  [SeoPackageComparisonController::class,   'index']);
        Route::get('subscriptions/active',        [SeoPackageSubscriptionController::class, 'active']);
        Route::post('subscriptions',              [SeoSubscriptionController::class,        'store']);
        Route::post('appointments',               [SeoPackageAppointmentController::class,  'store']);
        Route::get('appointments/{id}',           [SeoPackageAppointmentController::class,  'show']);
    });



    // SME Content — client routes
    Route::prefix('sme-content')->group(function () {
        // Appointments
        Route::get('appointments',         [SmeAppointmentController::class, 'index']);
        Route::post('appointments',        [SmeAppointmentController::class, 'store']);
        Route::get('appointments/{id}',    [SmeAppointmentController::class, 'show']);
        Route::delete('appointments/{id}', [SmeAppointmentController::class, 'destroy']);

        // Service tier listings
        Route::get('collaboration-services', [InternalCollaborationController::class, 'index']);
        Route::get('authored-services',      [AuthoredContentController::class,       'index']);
        Route::get('enhanced-services',      [EnhancedContentController::class,       'index']);
    });

    // Purchase groups
    Route::prefix('purchase-groups')->group(function () {
        Route::post('/',                       [PurchaseGroupController::class, 'store']);
        Route::get('/',                        [PurchaseGroupController::class, 'index']);
        Route::get('/{purchase_group_id}',     [PurchaseGroupController::class, 'show']);
    });

    // Order session comments
    Route::get('order-sessions/{session_id}/comments',  [OrderSessionCommentController::class, 'index']);
    Route::post('order-sessions/{session_id}/comments', [OrderSessionCommentController::class, 'store']);

    // Order-based comments (resolves session from order)
    Route::get('orders/{order_id}/comments',  [ClientOrderBasedCommentController::class, 'index']);
    Route::post('orders/{order_id}/comments', [ClientOrderBasedCommentController::class, 'store']);

    // Individual comment management
    Route::patch('order-comments/{comment}', [OrderCommentController::class, 'update']);
    Route::delete('order-comments/{comment}', [OrderCommentController::class, 'destroy']);

    // Broadcasting auth (JWT-based)
    Route::post('/broadcasting/auth', [BroadcastAuthController::class, 'authenticate']);

    // Two-factor authentication
    Route::prefix('2fa')->group(function () {
        Route::get('/status',  [TwoFactorController::class, 'status']);
        Route::post('/setup',  [TwoFactorController::class, 'setup']);
        Route::post('/verify', [TwoFactorController::class, 'verify']);
        Route::post('/disable', [TwoFactorController::class, 'disable']);
    });
});
