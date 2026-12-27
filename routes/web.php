<?php

use App\Http\Controllers\Auth\PasskeyController;
use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\Auth\SocialGoogleRegistrationController;
use App\Http\Controllers\Auth\SocialLinkedInController;
use App\Http\Controllers\Dashboard\SocialAuthSettingsController;
use App\Http\Controllers\Dashboard\SystemSecurityController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\CommerceSettlementController;
use App\Http\Controllers\CommerceOrderController;
use App\Http\Controllers\MarketplaceOrderReviewController;
use App\Http\Controllers\CommerceCartController;
use App\Http\Controllers\CommercePaymentMethodController;
use App\Http\Controllers\CommercePaymentController;
use App\Http\Controllers\StripeRefundController;
use App\Http\Controllers\ProfileEditorController;
use App\Http\Controllers\CreatorProfileSectionController;
use App\Http\Controllers\CreatorProfileItemController;
use App\Http\Controllers\BuilderController;
use App\Http\Controllers\AiDraftController;
use App\Http\Controllers\Dashboard\AiDraftSettingsController;
use App\Http\Controllers\SavedJobController;
use App\Http\Controllers\SavedListingController;
use App\Http\Controllers\Creator\CreatorProfileController;
use App\Http\Controllers\Creator\StudioAnalyticsController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PrivacyRequestController;
use App\Http\Controllers\Dashboard\PrivacyRequestManagerController;
use App\Http\Controllers\ContractArtifactController;
use App\Http\Controllers\PolicyAcknowledgementController;
use App\Http\Controllers\Dashboard\ComplianceRegisterController;
use App\Http\Controllers\FreelanceContractController;
use App\Http\Controllers\ContractMilestoneController;
use App\Http\Controllers\ContractCommunicationController;
use App\Http\Controllers\Dashboard\ContractOversightController;
use App\Http\Controllers\Dashboard\SiteSettingsController;
use App\Http\Controllers\Dashboard\VideoPlayerSettingsController;
use App\Http\Controllers\Dashboard\SmtpSettingsController;
use App\Http\Controllers\Dashboard\EmailTemplateController;
use App\Http\Controllers\Dashboard\EmailCampaignController;
use App\Http\Controllers\MarketingPreferenceController;
use App\Http\Controllers\Dashboard\SiteBrandingController;
use App\Http\Controllers\Dashboard\SiteSeoController;
use App\Http\Controllers\Dashboard\SeoManagerController;
use App\Http\Controllers\Dashboard\SiteSocialController;
use App\Http\Controllers\Dashboard\SiteLanguageController;
use App\Http\Controllers\Dashboard\SiteTypographyController;
use App\Http\Controllers\Dashboard\CloudStorageController;
use App\Http\Controllers\Dashboard\TurnstileProtectionController;
use App\Http\Controllers\SiteManifestController;
use App\Http\Controllers\Dashboard\CategoryManagerController;
use App\Http\Controllers\Dashboard\MarketplaceActionController;
use App\Http\Controllers\Dashboard\MarketplaceManagerController;
use App\Http\Controllers\Dashboard\MarketplaceCardFeaturesController;
use App\Http\Controllers\AccountNotificationController;
use App\Http\Controllers\Dashboard\NotificationAnalyticsController;
use App\Http\Controllers\ServiceInquiryController;
use App\Http\Controllers\ServiceDeliveryController;
use App\Http\Controllers\ProjectTrackingController;
use App\Http\Controllers\TrackingConversationController;
use App\Http\Controllers\Dashboard\ServiceManagerController;
use App\Http\Controllers\ResumeController;
use App\Http\Controllers\JobBoardController;
use App\Http\Controllers\DetailDiscussionController;
use App\Http\Controllers\Dashboard\JobManagerController;
use App\Http\Controllers\Account\ProductDownloadController;
use App\Http\Controllers\Creator\ProductVaultController;
use App\Http\Controllers\Dashboard\ProductVaultReviewController;
use App\Http\Controllers\Dashboard\ProductEntitlementController;
use App\Http\Controllers\LicenseController;
use App\Http\Controllers\Account\ProductLicenseController;
use App\Http\Controllers\Creator\ProductLicensesController;
use App\Http\Controllers\Dashboard\IssuedLicenseController;
use App\Http\Controllers\Dashboard\ProductSupportController;
use App\Http\Controllers\MediaLibraryController;
use App\Http\Controllers\Creator\ProductController as CreatorProductController;
use App\Http\Controllers\Dashboard\LicenseManagerController;
use App\Http\Controllers\Dashboard\ProductManagerController;
use App\Http\Controllers\DeveloperController;
use App\Http\Controllers\SecurityDashboardController;
use App\Http\Controllers\SecurityAlertController;
use App\Http\Controllers\SecurityAlertRuleController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Creator\ListingController as CreatorListingController;
use App\Http\Controllers\Creator\CreatorApplicationController;
use App\Http\Controllers\Dashboard\CreatorReviewController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Dashboard\ReviewQueueController;
use App\Http\Controllers\Dashboard\PreviewVisibilityController;
use App\Http\Controllers\Dashboard\UserManagerController;
use App\Http\Controllers\Dashboard\AccountVerificationController;
use App\Http\Controllers\Dashboard\UserOwnershipTransferController;
use App\Http\Controllers\Dashboard\CreatorBadgeController;
use App\Http\Controllers\Marketplace\ListingController;
use App\Http\Controllers\PolicyCenterController;
use App\Http\Controllers\ContentController;
use App\Http\Controllers\PostCommentController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\SupportTicketResourceController;
use App\Http\Controllers\KnowledgeBaseController;
use App\Http\Controllers\Dashboard\SupportCenterController;
use App\Http\Controllers\Dashboard\KnowledgeBaseController as KnowledgeBaseManagerController;
use App\Http\Controllers\Dashboard\FeatureManagerController;
use App\Http\Controllers\Dashboard\ContentManagerController;
use App\Http\Controllers\Dashboard\PostManagerController;
use App\Http\Controllers\Dashboard\PolicyManagerController;
use App\Http\Controllers\SeoController;
use App\Support\OrderReference;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class,'index'])->name('home');
Route::get('/creators', [CreatorProfileController::class,'directory'])->name('creators.index');
Route::get('/creators/{creator}', [CreatorProfileController::class,'show'])
    ->where('creator','[0-9]{8}')->name('creators.show');
Route::post('/locale', [LocaleController::class, 'update'])->name('locale.update');
Route::get('/site.webmanifest', SiteManifestController::class)->name('site.manifest');
Route::get('/receipts/verify/{reference}/{token}', [CommerceOrderController::class, 'verifyReceipt'])
    ->where(['reference' => OrderReference::DIGITS, 'token' => '[0-9a-f]{32}'])
    ->middleware('throttle:30,1,receipt-verification:')->name('commerce.receipts.verify');
Route::get('/receipts/verify/{reference}/{token}/details', [CommerceOrderController::class, 'verifyReceipt'])
    ->where(['reference' => OrderReference::DIGITS, 'token' => '[0-9a-f]{32}'])
    ->middleware(['auth', 'throttle:30,1,receipt-verification:'])->name('commerce.receipts.verify.details');
Route::get('/email/unsubscribe/{user}', [MarketingPreferenceController::class, 'confirm'])
    ->where('user', '[0-9]{8}')->middleware('signed:relative')->name('marketing.unsubscribe');
Route::post('/email/unsubscribe/{user}', [MarketingPreferenceController::class, 'unsubscribe'])
    ->where('user', '[0-9]{8}')->middleware(['signed:relative', 'throttle:10,1']);
Route::get('/blog', [ContentController::class, 'blog'])->name('blog');
Route::post('/blog/{content}/comments', [PostCommentController::class, 'store'])
    ->where('content', '[0-9]{9}_[a-z0-9-]+')
    ->middleware(['auth', 'throttle:5,1'])->name('blog.comments.store');
Route::delete('/blog/comments/{comment}', [PostCommentController::class, 'destroy'])
    ->middleware(['auth', 'throttle:15,1'])->name('blog.comments.destroy');
Route::get('/jobs', [JobBoardController::class, 'index'])->name('jobs');
Route::get('/jobs/{job}', [JobBoardController::class, 'show'])->name('jobs.show')
    ->where('job','[0-9]{9}-[a-z0-9-]+');
Route::get('/licenses', [LicenseController::class, 'show'])->name('license.show');
Route::get('/media/{publicId}/preview', [MediaLibraryController::class, 'preview'])
    ->where('publicId', '[0-9]{9}')->name('media.preview');
Route::get('/media/avatars/{publicId}/thumbnail', \App\Http\Controllers\PublicAvatarThumbnailController::class)
    ->where('publicId', '[0-9]{8}')->name('media.avatar-thumbnail');
Route::get('/support-center', [KnowledgeBaseController::class, 'index'])->name('support');
Route::get('/support-center/articles/{reference}-{slug}', [KnowledgeBaseController::class, 'show'])
    ->where(['reference'=>'[0-9]{8}','slug'=>'[a-z0-9-]+'])->name('support.article.show');
Route::get('/contact', fn () => redirect()->route('support'))->name('contact');
Route::get('/policy-center', [PolicyCenterController::class, 'index'])->name('policy-center');
Route::get('/policies', [PolicyCenterController::class, 'show'])->name('policy.show');
Route::get('/policies/{reference}-{slug}', [PolicyCenterController::class, 'showByReference'])
    ->where(['reference' => '[0-9]{8}', 'slug' => '[a-z0-9-]+'])->name('policy.reference.show');
Route::get('/search', [ListingController::class, 'search'])->name('marketplace.search');
foreach (['product', 'project', 'freelance', 'service'] as $type) {
    Route::get('/'.$type, fn (\Illuminate\Http\Request $request) => app(ListingController::class)->show($request, $type))->name('marketplace.'.$type);
}

// Dedicated authenticated pages for resource comments and private support.
// Preserve legacy indexed marketplace URLs after the storefront route change.
Route::get('/marketplace', [SeoController::class, 'legacyIndex'])->name('legacy.marketplace.index');
Route::get('/marketplace/category/{slug}', [SeoController::class, 'legacyCategory'])
    ->where('slug', '[a-z0-9-]+')->name('legacy.marketplace.category');
Route::get('/marketplace/{type}', [SeoController::class, 'legacyType'])
    ->whereIn('type', ['products', 'projects', 'services', 'freelance', 'freelancers'])
    ->name('legacy.marketplace.type');

// Public listing/job detail URLs remain unchanged.
Route::middleware('auth')->prefix('detail')->group(function (): void {
    Route::get('/{kind}/{reference}-{slug}/comments', [DetailDiscussionController::class,'comments'])
        ->name('detail.comments');
    Route::post('/{kind}/{reference}-{slug}/comments', [DetailDiscussionController::class,'storeComment'])
        ->middleware('throttle:8,1')->name('detail.comments.store');
    Route::patch('/{kind}/{reference}-{slug}/comments/{comment}', [DetailDiscussionController::class,'updateComment'])
        ->whereNumber('comment')->middleware('throttle:15,1')->name('detail.comments.update');
    Route::delete('/{kind}/{reference}-{slug}/comments/{comment}', [DetailDiscussionController::class,'destroyComment'])
        ->whereNumber('comment')->middleware('throttle:15,1')->name('detail.comments.destroy');
    Route::get('/{kind}/{reference}-{slug}/support', [DetailDiscussionController::class,'support'])
        ->name('detail.support');
    Route::post('/{kind}/{reference}-{slug}/support', [DetailDiscussionController::class,'storeSupport'])
        ->middleware('throttle:5,1')->name('detail.support.store');
    Route::post('/{kind}/{reference}-{slug}/support/resources', [DetailDiscussionController::class,'storeResource'])
        ->middleware('throttle:8,1')->name('detail.support.resources.store');
    Route::patch('/{kind}/{reference}-{slug}/support/resources/{resource}', [DetailDiscussionController::class,'updateResource'])
        ->whereNumber('resource')->middleware('throttle:12,1')->name('detail.support.resources.update');
    Route::delete('/{kind}/{reference}-{slug}/support/resources/{resource}', [DetailDiscussionController::class,'deleteResource'])
        ->whereNumber('resource')->middleware('throttle:12,1')->name('detail.support.resources.destroy');
});

Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback'])
    ->whereIn('provider', ['google', 'facebook', 'linkedin', 'github'])
    ->middleware('throttle:15,1,social-callback:')->block()->name('social.callback');
Route::get('/cart', [CommerceCartController::class, 'cart'])->block()->name('cart');
Route::post('/cart/{listing}', [CommerceCartController::class, 'add'])->where('listing', '[0-9]{9}')
    ->middleware('throttle:40,1')->block()->name('cart.add');
Route::delete('/cart/{listing}', [CommerceCartController::class, 'remove'])->where('listing', '[0-9]{9}')
    ->middleware('throttle:40,1')->block()->name('cart.remove');
Route::get('/checkout', [CommerceCartController::class, 'checkout'])->block()->name('checkout');
// Account email verification is independent of commerce and available to every role.
Route::middleware('auth')->group(function (): void {
    Route::get('/verify-email', [EmailVerificationController::class, 'show'])->name('verification.notice');
    Route::post('/verify-email', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:3,1,email-verification:')->block()->name('verification.send');
    Route::get('/verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->whereNumber('id')->middleware(['signed', 'throttle:10,1,email-verification-link:'])->name('verification.verify');
    Route::get('/email-verified', [EmailVerificationController::class, 'verified'])->name('verification.verified');
});
// Existing checkout URLs and signed links remain valid for previously sent emails.
Route::middleware('auth')->prefix('checkout')->name('checkout.')->group(function (): void {
    Route::get('/verify-email', [CommerceCartController::class, 'verification'])->name('verification');
    Route::post('/verify-email', [CommerceCartController::class, 'sendVerification'])
        ->middleware('throttle:3,1,email-verification:')->block()->name('verification.send');
    Route::get('/verify-email/{id}/{hash}', [CommerceCartController::class, 'verify'])
        ->whereNumber('id')->middleware(['signed', 'throttle:10,1'])->name('verify');
    Route::post('/{listing}', [CommerceOrderController::class, 'placeFromCart'])->where('listing', '[0-9]{9}')
        ->middleware('throttle:10,1')->name('place');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/auth/google/registration', [SocialGoogleRegistrationController::class, 'show'])
        ->middleware('throttle:10,1')->name('social.google.registration');
    Route::post('/auth/google/registration', [SocialGoogleRegistrationController::class, 'store'])
        ->middleware('throttle:5,1')->block()->name('social.google.registration.store');
    Route::get('/auth/linkedin/continue', [SocialLinkedInController::class, 'show'])
        ->middleware('throttle:10,1')->block()->name('social.linkedin.continue');
    Route::post('/auth/linkedin/confirmation-code', [SocialLinkedInController::class, 'sendCode'])
        ->middleware('throttle:5,1,linkedin-code:')->block()->name('social.linkedin.code');
    Route::post('/auth/linkedin/continue', [SocialLinkedInController::class, 'store'])
        ->middleware('throttle:8,1,linkedin-confirm:')->block()->name('social.linkedin.store');
    Route::get('/auth/{provider}/start', [SocialAuthController::class, 'start'])
        ->whereIn('provider', ['google', 'facebook', 'linkedin', 'github'])
        ->middleware('throttle:10,1,social-start:')->name('social.start');
    Route::post('/passkeys/sign-in/options', [PasskeyController::class, 'authenticationOptions'])
        ->middleware('throttle:10,1,passkey-login-options:')->block()->name('login.passkeys.options');
    Route::post('/passkeys/sign-in', [PasskeyController::class, 'authenticate'])
        ->middleware('throttle:10,1,passkey-login:')->block()->name('login.passkeys.authenticate');
    Route::get('/login', [AuthController::class, 'login'])->name('login');
    Route::post('/login', [AuthController::class, 'authenticate'])->name('login.store')->middleware('throttle:8,1');
    Route::get('/two-factor-challenge', [TwoFactorController::class,'challenge'])->name('login.two-factor');
    Route::post('/two-factor-challenge', [TwoFactorController::class,'verifyChallenge'])
        ->name('login.two-factor.verify')->middleware('throttle:5,1');
    Route::get('/register', [AuthController::class, 'register'])->name('register');
    Route::post('/register', [AuthController::class, 'store'])->name('register.store')->middleware('throttle:5,1');
    Route::get('/forgot-password', [AuthController::class, 'forgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->name('password.email')->middleware('throttle:3,1');
    Route::get('/reset-password/{token}', [AuthController::class, 'resetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'updatePassword'])->name('password.update')->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/builder', [BuilderController::class, 'show'])->name('builder');
    Route::patch('/builder/manage/{type}/{publicId}', [BuilderController::class, 'updateManaged'])
        ->where('type', 'product|project|freelance|service|job')->where('publicId', '[0-9]{9}')
        ->middleware(['capability:marketplace_review', 'throttle:15,1'])->name('builder.manage.update');
    Route::post('/builder/ai-drafts', [AiDraftController::class, 'generate'])
        ->name('builder.ai.generate')->middleware('throttle:4,1');
    Route::post('/builder/ai-drafts/{draft}/reviewed', [AiDraftController::class, 'reviewed'])
        ->whereNumber('draft')->name('builder.ai.reviewed')->middleware('throttle:10,1');
    Route::post('/builder/content/preview', [BuilderController::class, 'previewContent'])
        ->name('builder.content.preview')->middleware('throttle:30,1');
    Route::post('/builder/media', [MediaLibraryController::class, 'store'])
        ->name('builder.media.store')->middleware('throttle:30,1');
    Route::post('/builder/products/{product}/files', [ProductVaultController::class, 'storeFromBuilder'])
        ->name('builder.product.files.store')->middleware('role:freelancer,super_admin')->middleware('throttle:5,1');
    Route::patch('/builder', [BuilderController::class, 'updateJob'])
        ->name('builder.job.update')->middleware('throttle:10,1');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::middleware('role:super_admin')->group(function (): void {
        Route::get('/developer', [DeveloperController::class, 'index'])->name('developer.index');
        Route::get('/developer/docs', [DeveloperController::class, 'documentation'])->name('developer.docs');
        Route::post('/developer/tokens', [DeveloperController::class, 'store'])->name('developer.store')->middleware('throttle:5,1');
        Route::delete('/developer/tokens/{token}', [DeveloperController::class, 'revoke'])->name('developer.revoke')->middleware('throttle:10,1');
        Route::get('/security-dashboard', [SecurityDashboardController::class, 'index'])->name('security.index');
        Route::post('/security-dashboard/scan', [SecurityAlertController::class, 'scan'])
            ->name('security.alerts.scan')->middleware('throttle:2,1');
        Route::post('/security-dashboard/rules', [SecurityAlertRuleController::class, 'store'])
            ->name('security.rules.store')->middleware('throttle:10,1');
        Route::patch('/security-dashboard/rules/{rule}', [SecurityAlertRuleController::class, 'update'])
            ->name('security.rules.update')->middleware('throttle:20,1');
        Route::delete('/security-dashboard/rules/{rule}', [SecurityAlertRuleController::class, 'destroy'])
            ->name('security.rules.destroy')->middleware('throttle:10,1');
        Route::patch('/security-dashboard/alerts/{alert}/acknowledge', [SecurityAlertController::class, 'acknowledge'])
            ->name('security.alerts.acknowledge')->middleware('throttle:30,1');
    });
    // Private private-ticket resources are authorized per ticket owner or
    // support capability. Secrets require separate explicit permission to reveal.
    Route::get('/support-ticket-attachments/{attachment}', [SupportTicketResourceController::class, 'download'])
        ->whereUuid('attachment')->middleware('throttle:30,1')->name('support.attachments.download');
    Route::get('/support-ticket-attachments/{attachment}/preview', [SupportTicketResourceController::class, 'preview'])
        ->whereUuid('attachment')->middleware('throttle:60,1')->name('support.attachments.preview');
    Route::post('/support-ticket-credentials/{ticket}', [SupportTicketResourceController::class, 'credentialStore'])
        ->whereNumber('ticket')->middleware('throttle:5,1')->name('support.credentials.store');
    Route::post('/support-ticket-credentials/{credential}/reveal', [SupportTicketResourceController::class, 'credentialReveal'])
        ->whereUuid('credential')->middleware('throttle:10,1')->name('support.credentials.reveal');
    Route::delete('/support-ticket-credentials/{credential}', [SupportTicketResourceController::class, 'credentialRevoke'])
        ->whereUuid('credential')->middleware('throttle:10,1')->name('support.credentials.revoke');
    // Private support tickets live inside every signed-in role's account workspace.
    // Keep the historical routes below for existing notification links/bookmarks.
    Route::prefix('account/support-tickets')->name('account.support.')->group(function (): void {
        Route::get('/', [SupportController::class, 'index'])->name('index');
        Route::get('/create', [SupportController::class, 'create'])->name('create');
        Route::post('/', [SupportController::class, 'store'])->middleware('throttle:5,1,support-ticket-create:')->name('store');
        Route::get('/{ticket}', [SupportController::class, 'show'])->whereNumber('ticket')->name('show');
        Route::post('/{ticket}/reply', [SupportController::class, 'reply'])
            ->whereNumber('ticket')->middleware('throttle:10,1')->name('reply');
        Route::get('/{ticket}/edit', [SupportController::class, 'edit'])->whereNumber('ticket')->name('edit');
        Route::patch('/{ticket}', [SupportController::class, 'update'])
            ->whereNumber('ticket')->middleware('throttle:10,1')->name('update');
        Route::delete('/{ticket}', [SupportController::class, 'destroy'])
            ->whereNumber('ticket')->middleware('throttle:5,1')->name('destroy');
    });
    // Keep account ticket URLs for existing bookmarks and notifications.
    // Primary ticket workspace URLs are scoped to each role; staff access to
    // other people's tickets remains capability-gated under /dashboard/support-center.
    foreach ([
        ['prefix' => 'dashboard/support-tickets', 'name' => 'dashboard.support-tickets.', 'roles' => 'super_admin,admin,staff'],
        ['prefix' => 'studio/support-tickets', 'name' => 'studio.support-tickets.', 'roles' => 'freelancer,super_admin'],
    ] as $ticketWorkspace) {
        Route::prefix($ticketWorkspace['prefix'])->name($ticketWorkspace['name'])
            ->middleware('role:'.$ticketWorkspace['roles'])
            ->group(function (): void {
                Route::get('/', [SupportController::class, 'index'])->name('index');
                Route::get('/create', [SupportController::class, 'create'])->name('create');
                Route::post('/', [SupportController::class, 'store'])
                    ->middleware('throttle:5,1,support-ticket-create:')->name('store');
                Route::get('/{ticket}', [SupportController::class, 'show'])->whereNumber('ticket')->name('show');
                Route::post('/{ticket}/reply', [SupportController::class, 'reply'])
                    ->whereNumber('ticket')->middleware('throttle:10,1')->name('reply');
                Route::get('/{ticket}/edit', [SupportController::class, 'edit'])->whereNumber('ticket')->name('edit');
                Route::patch('/{ticket}', [SupportController::class, 'update'])
                    ->whereNumber('ticket')->middleware('throttle:10,1')->name('update');
                Route::delete('/{ticket}', [SupportController::class, 'destroy'])
                    ->whereNumber('ticket')->middleware('throttle:5,1')->name('destroy');
            });
    }
    Route::get('/support-center/tickets', [SupportController::class, 'index'])->name('support.tickets');
    Route::post('/support-center', [SupportController::class, 'store'])->name('support.store')->middleware('throttle:5,1,support-ticket-create:');
    Route::get('/support-center/{ticket}', [SupportController::class, 'show'])->whereNumber('ticket')->name('support.show');
    Route::post('/support-center/{ticket}/reply', [SupportController::class, 'reply'])->whereNumber('ticket')->name('support.reply')->middleware('throttle:10,1');
    Route::get('/privacy-requests', [PrivacyRequestController::class,'index'])->name('privacy.index');
    Route::post('/privacy-requests', [PrivacyRequestController::class,'store'])
        ->name('privacy.store')->middleware('throttle:3,1');
    Route::get('/privacy-requests/{privacyRequest}', [PrivacyRequestController::class,'show'])
        ->name('privacy.show')->where('privacyRequest','[0-9]{9}');
    Route::patch('/privacy-requests/{privacyRequest}/close', [PrivacyRequestController::class,'close'])
        ->name('privacy.close')->where('privacyRequest','[0-9]{9}');
    Route::get('/account/policy-receipts', [PolicyAcknowledgementController::class,'index'])->name('account.policy-receipts');
    Route::prefix('account/orders')->name('account.orders.')->group(function (): void {
        Route::get('/', [CommerceOrderController::class, 'index'])->name('index');
        Route::get('/new/{listing}', [CommerceOrderController::class, 'create'])->where('listing', '[0-9]{9}')->name('create');
        Route::post('/new/{listing}', [CommerceOrderController::class, 'store'])->where('listing', '[0-9]{9}')
            ->middleware('throttle:10,1,commerce-order-create:')->name('store');
        Route::get('/{number}', [CommerceOrderController::class, 'show'])->where('number', OrderReference::ROUTE)->name('show');
        Route::post('/{number}/review', [MarketplaceOrderReviewController::class, 'store'])->whereUuid('number')
            ->middleware('throttle:10,1,commerce-review-create:')->name('review.store');
        Route::get('/{number}/receipt', [CommerceOrderController::class, 'receipt'])->where('number', OrderReference::ROUTE)->name('receipt');
        Route::post('/{number}/receipt/email', [CommerceOrderController::class, 'emailReceipt'])->where('number', OrderReference::ROUTE)
            ->middleware('throttle:5,1,commerce-email-receipt:')->name('receipt.email');
        Route::patch('/{number}/cancel', [CommerceOrderController::class, 'cancel'])->whereUuid('number')
            ->middleware('throttle:10,1')->name('cancel');
        Route::patch('/{number}/payment-method', [CommerceOrderController::class, 'updatePaymentMethod'])->whereUuid('number')
            ->middleware('throttle:10,1')->name('payment-method');
        Route::post('/{number}/payments/start', [CommercePaymentController::class, 'start'])->whereUuid('number')
            ->middleware('throttle:10,1')->name('payment.start');
        Route::post('/{number}/payments/manual', [CommercePaymentController::class, 'submit'])->whereUuid('number')
            ->middleware('throttle:10,1,commerce-receipt-submit:')->name('payment.submit');
        Route::get('/{number}/payments/{payment}/return', [CommercePaymentController::class, 'returned'])
            ->whereUuid(['number', 'payment'])->name('payment.return');
        Route::get('/{number}/payments/{payment}/baray-status', [CommercePaymentController::class, 'barayStatus'])
            ->whereUuid(['number', 'payment'])->middleware('throttle:30,1')->name('payment.baray-status');
        Route::post('/{number}/payments/{payment}/verify', [CommercePaymentController::class, 'verify'])
            ->whereUuid(['number', 'payment'])->middleware('throttle:20,1')->name('payment.verify');
        Route::get('/{number}/payments/{payment}/qr', [CommercePaymentController::class, 'orderQr'])
            ->whereUuid(['number', 'payment'])->middleware('throttle:30,1')->name('payment.order-qr');
        Route::get('/{number}/payment-qr/{method}', [CommercePaymentController::class, 'qr'])
            ->whereUuid('number')->whereNumber('method')->name('payment.qr');
    });
    Route::post('/policies/acknowledgements/{publication}', [PolicyAcknowledgementController::class,'acknowledge'])
        ->name('policy.acknowledge')->middleware('throttle:10,1');
    Route::get('/account/saved-jobs', [SavedJobController::class,'index'])->name('account.saved-jobs');
    Route::post('/account/saved-jobs/{job}', [SavedJobController::class,'store'])
        ->name('saved-jobs.store')->middleware('throttle:20,1');
    Route::delete('/account/saved-jobs/{job}', [SavedJobController::class,'destroy'])
        ->name('saved-jobs.destroy')->middleware('throttle:20,1');
    Route::get('/account/saved-listings', [SavedListingController::class,'index'])->name('account.saved-listings');
    Route::post('/account/saved-listings/{listing}', [SavedListingController::class,'store'])
        ->name('saved-listings.store')->middleware('throttle:20,1');
    Route::delete('/account/saved-listings/{listing}', [SavedListingController::class,'destroy'])
        ->name('saved-listings.destroy')->middleware('throttle:20,1');
    Route::get('/account/notifications', [AccountNotificationController::class, 'index'])->name('account.notifications');
    Route::patch('/account/notifications/marketplace-news', [MarketingPreferenceController::class, 'update'])
        ->middleware('throttle:10,1,marketplace-news-preference:')->name('account.marketing.update');
    Route::get('/account/notifications/tray', [AccountNotificationController::class, 'tray'])
        ->name('account.notifications.tray')->middleware('throttle:30,1');
    Route::patch('/account/notifications/read-all', [AccountNotificationController::class, 'readAll'])->name('account.notifications.read-all');
    Route::patch('/account/notifications/{notification}', [AccountNotificationController::class, 'read'])->name('account.notifications.read');
    Route::get('/account/tracking', [ProjectTrackingController::class, 'customerIndex'])->name('account.tracking.index');
    Route::get('/tracking/orders/{reference}', [ProjectTrackingController::class, 'show'])
        ->where('reference', OrderReference::ROUTE)->name('tracking.orders.show');
    // Read polling must never exhaust the private chat mutation rate limit.
    Route::get('/tracking/orders/{reference}/conversation-topics', [TrackingConversationController::class, 'topics'])
        ->where('reference', OrderReference::ROUTE)->middleware('throttle:90,1,tracking-chat-read:')->name('tracking.conversation.topics');
    Route::post('/tracking/orders/{reference}/conversation-topics', [TrackingConversationController::class, 'createTopic'])
        ->where('reference', OrderReference::ROUTE)->middleware('throttle:20,1,tracking-chat-write:')->name('tracking.conversation.topics.create');
    Route::patch('/tracking/orders/{reference}/conversation-topics/{topic}', [TrackingConversationController::class, 'updateTopic'])
        ->where('reference', OrderReference::ROUTE)->whereNumber('topic')->middleware('throttle:20,1,tracking-chat-write:')->name('tracking.conversation.topics.update');
    Route::get('/tracking/orders/{reference}/conversation', [TrackingConversationController::class, 'messages'])
        ->where('reference', OrderReference::ROUTE)->middleware('throttle:90,1,tracking-chat-read:')->name('tracking.conversation.messages');
    Route::post('/tracking/orders/{reference}/conversation', [TrackingConversationController::class, 'send'])
        ->where('reference', OrderReference::ROUTE)->middleware('throttle:20,1,tracking-chat-write:')->name('tracking.conversation.send');
    Route::patch('/tracking/orders/{reference}/conversation/{message}', [TrackingConversationController::class, 'update'])
        ->where('reference', OrderReference::ROUTE)->whereNumber('message')->middleware('throttle:20,1,tracking-chat-edit:')->name('tracking.conversation.update');
    Route::delete('/tracking/orders/{reference}/conversation/{message}', [TrackingConversationController::class, 'withdraw'])
        ->where('reference', OrderReference::ROUTE)->whereNumber('message')->middleware('throttle:20,1,tracking-chat-edit:')->name('tracking.conversation.withdraw');
    Route::get('/tracking/orders/{reference}/attachments/{attachment}', [TrackingConversationController::class, 'download'])
        ->where('reference', OrderReference::ROUTE)->whereUuid('attachment')
        ->middleware('throttle:30,1')->name('tracking.conversation.attachment');
    Route::post('/tracking/orders/{reference}/one-time', [TrackingConversationController::class, 'shareOnce'])
        ->where('reference', OrderReference::ROUTE)->middleware('throttle:5,1')->name('tracking.one-time.share');
    Route::post('/tracking/orders/{reference}/one-time/{note}/open', [TrackingConversationController::class, 'openOnce'])
        ->where('reference', OrderReference::ROUTE)->whereUuid('note')
        ->middleware('throttle:6,1')->name('tracking.one-time.open');
    Route::post('/tracking/orders/{reference}/one-time/{note}/revoke', [TrackingConversationController::class, 'revokeOnce'])
        ->where('reference', OrderReference::ROUTE)->whereUuid('note')
        ->middleware('throttle:6,1')->name('tracking.one-time.revoke');
    Route::post('/tracking/orders/{reference}/tasks', [ProjectTrackingController::class, 'addTask'])
        ->where('reference', OrderReference::ROUTE)->middleware('throttle:12,1')->name('tracking.tasks.store');
    Route::patch('/tracking/orders/{reference}/tasks/{task}', [ProjectTrackingController::class, 'updateTask'])
        ->where('reference', OrderReference::ROUTE)->whereNumber('task')
        ->middleware('throttle:20,1')->name('tracking.tasks.update');
    Route::post('/tracking/orders/{reference}/resources', [ProjectTrackingController::class, 'addResource'])
        ->where('reference', OrderReference::ROUTE)->middleware('throttle:12,1')->name('tracking.resources.store');
    Route::patch('/tracking/orders/{reference}/resources/{resource}', [ProjectTrackingController::class, 'updateResource'])
        ->where('reference', OrderReference::ROUTE)->whereNumber('resource')
        ->middleware('throttle:20,1')->name('tracking.resources.update');
    Route::delete('/tracking/orders/{reference}/resources/{resource}', [ProjectTrackingController::class, 'deleteResource'])
        ->where('reference', OrderReference::ROUTE)->whereNumber('resource')
        ->middleware('throttle:12,1')->name('tracking.resources.destroy');
    Route::post('/tracking/orders/{reference}/extensions', [ProjectTrackingController::class, 'requestExtension'])
        ->where('reference', OrderReference::ROUTE)->middleware('throttle:6,1')->name('tracking.extensions.store');
    Route::patch('/tracking/orders/{reference}/extensions/{extension}', [ProjectTrackingController::class, 'decideExtension'])
        ->where('reference', OrderReference::ROUTE)->whereNumber('extension')
        ->middleware('throttle:8,1')->name('tracking.extensions.decide');
    Route::get('/account/inquiries', [ServiceInquiryController::class, 'index'])->name('account.inquiries');
    Route::get('/inquiries/{inquiry}', [ServiceInquiryController::class, 'show'])->name('inquiries.show');
    Route::post('/inquiries/for/{listing}', [ServiceInquiryController::class, 'store'])
        ->name('inquiries.store')->middleware('throttle:5,1');
    Route::post('/inquiries/{inquiry}/reply', [ServiceInquiryController::class, 'reply'])
        ->name('inquiries.reply')->middleware('throttle:20,1,inquiry-reply:');
    Route::patch('/inquiries/{inquiry}/close', [ServiceInquiryController::class, 'close'])->name('inquiries.close');
    Route::prefix('/inquiries/{inquiry}/delivery')->name('inquiries.delivery.')->group(function (): void {
        Route::post('/requirements', [ServiceDeliveryController::class, 'requirements'])->middleware('throttle:10,1,service-requirements:')->name('requirements');
        Route::post('/', [ServiceDeliveryController::class, 'submit'])->middleware('throttle:10,1,service-delivery-submit:')->name('submit');
        Route::patch('/', [ServiceDeliveryController::class, 'decide'])->middleware('throttle:10,1,service-delivery-decision:')->name('decide');
        Route::get('/{delivery}/download', [ServiceDeliveryController::class, 'download'])
            ->whereNumber('delivery')->middleware('throttle:30,1,service-delivery-download:')->name('download');
    });
    Route::get('/resume-builder', [ResumeController::class, 'edit'])->name('resume.edit');
    Route::patch('/resume-builder', [ResumeController::class, 'update'])->name('resume.update');
    Route::get('/contracts', [FreelanceContractController::class,'index'])->name('contracts.index');
    Route::post('/contracts', [FreelanceContractController::class,'store'])->name('contracts.store')->middleware('throttle:5,1');
    Route::get('/contracts/{contract}', [FreelanceContractController::class,'show'])->name('contracts.show');
    Route::post('/contracts/{contract}/milestones', [FreelanceContractController::class,'addMilestone'])->name('contracts.milestones.store');
    Route::delete('/contract-milestones/{milestone}', [FreelanceContractController::class,'removeMilestone'])->name('contracts.milestones.destroy');
    Route::post('/contracts/{contract}/offer', [FreelanceContractController::class,'offer'])->name('contracts.offer');
    Route::post('/contracts/{contract}/respond', [FreelanceContractController::class,'respond'])->name('contracts.respond');
    Route::post('/contracts/{contract}/cancel', [FreelanceContractController::class,'cancel'])->name('contracts.cancel');
    Route::post('/contracts/{contract}/acknowledge-completion', [FreelanceContractController::class,'acknowledgeCompletion'])->name('contracts.acknowledge');
    Route::post('/contracts/{contract}/complete', [FreelanceContractController::class,'complete'])->name('contracts.complete');
    Route::get('/contract-submissions/{submission}/artifact', [ContractArtifactController::class,'download'])
        ->name('contracts.artifacts.download')->middleware('throttle:10,1');
    Route::post('/contract-milestones/{milestone}/deliver', [ContractMilestoneController::class,'deliver'])
        ->name('contracts.milestones.deliver')->middleware('throttle:8,1');
    Route::post('/contract-milestones/{milestone}/review', [ContractMilestoneController::class,'review'])
        ->name('contracts.milestones.review');
    Route::post('/contracts/{contract}/messages', [ContractCommunicationController::class,'message'])
        ->name('contracts.messages.store')->middleware('throttle:20,1');
    Route::post('/contracts/{contract}/disputes', [ContractCommunicationController::class,'dispute'])
        ->name('contracts.disputes.store')->middleware('throttle:2,1');
    Route::get('/my-jobs', [JobBoardController::class, 'mine'])->name('jobs.mine');
    Route::post('/my-jobs', [JobBoardController::class, 'store'])->name('jobs.store')->middleware('throttle:5,1');
    Route::patch('/my-jobs/{job}/close', [JobBoardController::class, 'close'])->name('jobs.close');
    Route::get('/my-jobs/{job}/proposals', [JobBoardController::class, 'proposals'])->name('jobs.proposals');
    Route::patch('/my-jobs/proposals/{proposal}', [JobBoardController::class, 'decide'])->name('jobs.proposals.decide');
    Route::post('/jobs/{job}/apply', [JobBoardController::class, 'apply'])
        ->name('jobs.apply')->middleware('throttle:5,1');
    Route::get('/my-proposals', [JobBoardController::class, 'applied'])->name('jobs.applied');
    Route::get('/account/licenses', [ProductLicenseController::class, 'index'])->name('account.licenses.index');
    Route::post('/account/licenses/{license}/reveal', [ProductLicenseController::class, 'reveal'])
        ->name('account.licenses.reveal')->middleware('throttle:5,1');
    Route::patch('/account/licenses/{license}/domain', [ProductLicenseController::class, 'changeDomain'])
        ->name('account.licenses.domain')->middleware('throttle:4,1');
    Route::post('/account/licenses/{license}/reset-installations', [ProductLicenseController::class,'resetInstallations'])
        ->name('account.licenses.reset')->middleware('throttle:3,1');
    Route::post('/account/licenses/{license}/support-renewals', [ProductLicenseController::class,'requestSupport'])
        ->name('account.licenses.support.request')->middleware('throttle:3,1');
    // Every signed-in member can manage only their own Media Library.
    Route::get('/account/media-library', [MediaLibraryController::class, 'index'])->name('account.media.index');
    Route::post('/account/media-library', [MediaLibraryController::class, 'store'])
        ->name('account.media.store')->middleware('throttle:10,1');
    Route::patch('/account/media-library/{asset}', [MediaLibraryController::class, 'update'])->name('account.media.update');
    Route::delete('/account/media-library/{asset}', [MediaLibraryController::class, 'destroy'])->name('account.media.destroy');
    Route::get('/account/downloads', [ProductDownloadController::class, 'index'])->name('account.downloads');
    Route::get('/account/downloads/{entitlement}/versions', [ProductDownloadController::class,'versions'])->name('account.downloads.versions')->middleware('throttle:30,1');
    Route::get('/account/downloads/{entitlement}/versions/{release}/file', [ProductDownloadController::class,'downloadVersion'])->name('account.downloads.version.file')->middleware('throttle:10,1');
    Route::get('/account/downloads/{entitlement}/file', [ProductDownloadController::class, 'download'])
        ->name('account.downloads.file')->middleware('throttle:10,1');
    Route::get('/account', [AccountController::class, 'index'])->name('account');
    Route::patch('/account', [AccountController::class, 'update'])->name('account.update');
    Route::get('/account/security', [TwoFactorController::class,'settings'])->name('account.security');
    Route::prefix('account/security')->group(function (): void {
        Route::post('/passkeys/options', [PasskeyController::class, 'registrationOptions'])
            ->middleware('throttle:6,1,passkey-enroll-options:')->block()->name('account.passkeys.options');
        Route::post('/passkeys', [PasskeyController::class, 'register'])
            ->middleware('throttle:6,1,passkey-enroll:')->block()->name('account.passkeys.register');
        Route::delete('/passkeys/{passkey}', [PasskeyController::class, 'destroy'])->whereNumber('passkey')
            ->middleware('throttle:6,1,passkey-remove:')->name('account.passkeys.destroy');
        Route::post('/social/{provider}', [SocialAuthController::class, 'connect'])
            ->whereIn('provider', ['google', 'facebook', 'linkedin', 'github'])
            ->middleware('throttle:6,1,social-connect:')->name('account.social.connect');
        Route::delete('/social/{provider}', [SocialAuthController::class, 'disconnect'])
            ->whereIn('provider', ['google', 'facebook', 'linkedin', 'github'])
            ->middleware('throttle:6,1,social-disconnect:')->name('account.social.disconnect');
    });
    Route::post('/account/security/two-factor/begin', [TwoFactorController::class,'begin'])
        ->name('account.security.begin')->middleware('throttle:5,1,two-factor-begin:')->block();
    Route::post('/account/security/two-factor/enable', [TwoFactorController::class,'enable'])
        ->name('account.security.enable')->middleware('throttle:5,1,two-factor-verify:')->block();
    Route::post('/account/security/two-factor/cancel', [TwoFactorController::class, 'cancel'])
        ->name('account.security.cancel')->middleware('throttle:10,1,two-factor-cancel:')->block();
    Route::delete('/account/security/two-factor/authenticators/{device}', [TwoFactorController::class, 'removeDevice'])
        ->where('device', 'legacy|[0-9a-f-]{36}')->name('account.security.authenticators.destroy')->middleware('throttle:5,1,two-factor-remove:')->block();
    Route::post('/account/security/two-factor/disable', [TwoFactorController::class,'disable'])
        ->name('account.security.disable')->middleware('throttle:5,1,two-factor-disable:')->block();
    Route::get('/account/profile', [ProfileEditorController::class, 'editSelf'])->name('account.profile.edit');
    Route::patch('/account/profile', [ProfileEditorController::class, 'updateSelf'])->name('account.profile.update')->middleware('throttle:10,1');
    Route::post('/account/profile/items', [CreatorProfileItemController::class, 'storeSelf'])->name('account.profile.items.store')->middleware('throttle:20,1');
    Route::patch('/account/profile/items/order', [CreatorProfileSectionController::class, 'orderItemsSelf'])->name('account.profile.items.order')->middleware('throttle:30,1');
    Route::patch('/account/profile/items/{item}', [CreatorProfileItemController::class, 'updateSelf'])->name('account.profile.items.update')->middleware('throttle:20,1');
    Route::delete('/account/profile/items/{item}', [CreatorProfileItemController::class, 'destroySelf'])->name('account.profile.items.destroy')->middleware('throttle:20,1');
    Route::post('/account/profile/sections', [CreatorProfileSectionController::class, 'storeSelf'])->name('account.profile.sections.store')->middleware('throttle:10,1');
    Route::patch('/account/profile/sections/order', [CreatorProfileSectionController::class, 'orderSelf'])->name('account.profile.sections.order')->middleware('throttle:30,1');
    Route::patch('/account/profile/sections/{section}', [CreatorProfileSectionController::class, 'updateSelf'])->name('account.profile.sections.update')->middleware('throttle:20,1');
    Route::delete('/account/profile/sections/{section}', [CreatorProfileSectionController::class, 'destroySelf'])->name('account.profile.sections.destroy')->middleware('throttle:10,1');
    Route::get('/studio', [AccountController::class, 'studio'])->name('studio');
    Route::get('/creator', function (\Illuminate\Http\Request $request) {
        $user = $request->user();

        return $user->isCreator()
            ? app(AccountController::class)->studio($request)
            : redirect(in_array($user->role, ['customer', 'subscriber'], true)
                ? route('creator.apply')
                : '/account?='.$user->public_id);
    })->name('creator');
    Route::get('/creator/apply', [CreatorApplicationController::class, 'show'])->name('creator.apply');
    Route::post('/creator/apply', [CreatorApplicationController::class, 'submit'])->name('creator.apply.store')->middleware('throttle:3,1');
    Route::middleware('role:freelancer,super_admin')->prefix('studio')->group(function (): void {
        Route::get('/analytics/data', [StudioAnalyticsController::class, 'data'])->name('studio.analytics.data');
        Route::post('/analytics/preferences', [StudioAnalyticsController::class, 'preferences'])->name('studio.analytics.preferences')->middleware('throttle:10,1');
        Route::post('/analytics/time', [StudioAnalyticsController::class, 'logTime'])->name('studio.analytics.time.store')->middleware('throttle:20,1');
        Route::delete('/analytics/time/{entry}', [StudioAnalyticsController::class, 'deleteTime'])->whereNumber('entry')->name('studio.analytics.time.destroy')->middleware('throttle:20,1');
        Route::post('/analytics/expense', [StudioAnalyticsController::class, 'logExpense'])->name('studio.analytics.expense.store')->middleware('throttle:20,1');
        Route::delete('/analytics/expense/{entry}', [StudioAnalyticsController::class, 'deleteExpense'])->whereNumber('entry')->name('studio.analytics.expense.destroy')->middleware('throttle:20,1');
        Route::get('/tracking', [ProjectTrackingController::class, 'creatorIndex'])->name('studio.tracking.index');
        Route::get('/orders', [CommerceOrderController::class, 'index'])->name('studio.orders.index');
        Route::get('/orders/{number}', [CommerceOrderController::class, 'show'])->where('number', OrderReference::ROUTE)->name('studio.orders.show');
        Route::get('/orders/{number}/receipt', [CommerceOrderController::class, 'receipt'])->where('number', OrderReference::ROUTE)->name('studio.orders.receipt');
        Route::get('/sales-settlements', [CommerceSettlementController::class, 'index'])->name('studio.commerce-operations');
        Route::get('/sales-settlements/statement.csv', [CommerceSettlementController::class, 'statement'])
            ->middleware('throttle:10,1')->name('studio.commerce-operations.statement');
        Route::get('/profile', [CreatorProfileController::class,'edit'])->name('studio.profile.edit');
        Route::patch('/profile', [CreatorProfileController::class,'update'])
            ->name('studio.profile.update')->middleware('throttle:10,1');
        Route::post('/profile/items', [CreatorProfileItemController::class, 'storeSelf'])->name('studio.profile.items.store')->middleware('throttle:20,1');
        Route::patch('/profile/items/order', [CreatorProfileSectionController::class, 'orderItemsSelf'])->name('studio.profile.items.order')->middleware('throttle:30,1');
        Route::patch('/profile/items/{item}', [CreatorProfileItemController::class, 'updateSelf'])->name('studio.profile.items.update')->middleware('throttle:20,1');
        Route::delete('/profile/items/{item}', [CreatorProfileItemController::class, 'destroySelf'])->name('studio.profile.items.destroy')->middleware('throttle:20,1');
        Route::post('/profile/sections', [CreatorProfileSectionController::class, 'storeSelf'])->name('studio.profile.sections.store')->middleware('throttle:10,1');
        Route::patch('/profile/sections/order', [CreatorProfileSectionController::class, 'orderSelf'])->name('studio.profile.sections.order')->middleware('throttle:30,1');
        Route::patch('/profile/sections/{section}', [CreatorProfileSectionController::class, 'updateSelf'])->name('studio.profile.sections.update')->middleware('throttle:20,1');
        Route::delete('/profile/sections/{section}', [CreatorProfileSectionController::class, 'destroySelf'])->name('studio.profile.sections.destroy')->middleware('throttle:10,1');
        Route::get('/inquiries', [ServiceInquiryController::class, 'index'])->name('studio.inquiries');
        Route::get('/listings', [CreatorListingController::class, 'index'])->name('studio.listings');
        Route::post('/listings', [CreatorListingController::class, 'store'])->name('studio.listings.store')->middleware('throttle:10,1');
        Route::patch('/listings/{listing}', [CreatorListingController::class, 'update'])->name('studio.listings.update');
        Route::patch('/listings/{listing}/status', [CreatorListingController::class, 'changeStatus'])->name('studio.listings.status');
        Route::delete('/listings/{listing}', [CreatorListingController::class, 'destroy'])->name('studio.listings.destroy');
        Route::get('/products/{product}/releases', [ProductVaultController::class, 'index'])->name('studio.vault.index');
        Route::patch('/products/{product}/releases/{version}/rights', [ProductVaultController::class,'evidence'])
            ->name('studio.vault.rights');
        Route::post('/products/{product}/releases', [ProductVaultController::class, 'store'])
            ->name('studio.vault.store')->middleware('throttle:5,1');
        Route::prefix('/products/{product}/release-uploads')->name('studio.vault.upload.')->group(function (): void {
            Route::post('/', [ProductVaultController::class,'startUpload'])->name('start')->middleware('throttle:10,1,vault-upload-start:');
            Route::get('/{upload}', [ProductVaultController::class,'uploadProgress'])->whereUuid('upload')->name('progress')->middleware('throttle:90,1,vault-upload-progress:');
            Route::post('/{upload}/chunk', [ProductVaultController::class,'uploadChunk'])->whereUuid('upload')->name('chunk')->middleware('throttle:180,1,vault-upload-chunk:');
            Route::post('/{upload}/complete', [ProductVaultController::class,'completeUpload'])->whereUuid('upload')->name('complete')->middleware('throttle:5,1,vault-upload-complete:');
            Route::delete('/{upload}', [ProductVaultController::class,'cancelUpload'])->whereUuid('upload')->name('cancel')->middleware('throttle:10,1,vault-upload-cancel:');
        });
        Route::get('/licenses', [ProductLicensesController::class,'index'])->name('studio.licenses.index');
        Route::post('/licenses/{license}/request-review', [ProductLicensesController::class,'requestReview'])
            ->name('studio.licenses.request-review')->middleware('throttle:3,1');
        Route::get('/products', [CreatorProductController::class, 'index'])->name('studio.products.index');
        Route::post('/products', [CreatorProductController::class, 'store'])->name('studio.products.store')->middleware('throttle:10,1');
        Route::patch('/products/{product}', [CreatorProductController::class, 'update'])->name('studio.products.update')->middleware('throttle:10,1');
        Route::get('/media-library', [MediaLibraryController::class, 'index'])->name('studio.media.index');
        Route::post('/media-library', [MediaLibraryController::class, 'store'])->name('studio.media.store')->middleware('throttle:10,1');
        Route::patch('/media-library/{asset}', [MediaLibraryController::class, 'update'])->name('studio.media.update');
        Route::delete('/media-library/{asset}', [MediaLibraryController::class, 'destroy'])->name('studio.media.destroy');
    });

    Route::prefix('dashboard')->middleware('role:super_admin,admin,staff')->group(function (): void {
        Route::prefix('tracking')->name('dashboard.tracking.')->middleware('capability:project_tracking')->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'index'])->name('index');
            Route::get('/{reference}', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'show'])
                ->where('reference', OrderReference::ROUTE)->name('show');
            Route::prefix('{reference}')->where(['reference'=>OrderReference::ROUTE])->middleware('throttle:20,1,tracking-admin-write:')->group(function (): void {
                Route::post('/record', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'store'])->name('store');
                Route::patch('/record', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'update'])->name('update');
                Route::delete('/record', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'archive'])->name('archive');
                Route::patch('/record/restore', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'restore'])->name('restore');
                Route::post('/tasks', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'storeTask'])->name('tasks.store');
                Route::patch('/tasks/{task}', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'updateTask'])->whereNumber('task')->name('tasks.update');
                Route::delete('/tasks/{task}', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'destroyTask'])->whereNumber('task')->name('tasks.destroy');
                Route::post('/resources', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'storeResource'])->name('resources.store');
                Route::patch('/resources/{resource}', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'updateResource'])->whereNumber('resource')->name('resources.update');
                Route::delete('/resources/{resource}', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'destroyResource'])->whereNumber('resource')->name('resources.destroy');
                Route::post('/notifications', [\App\Http\Controllers\Dashboard\ProjectTrackingManagementController::class, 'notify'])->middleware('throttle:5,1,tracking-admin-notice:')->name('notify');
            });
        });
        Route::get('/profile', [ProfileEditorController::class, 'editSelf'])->name('dashboard.profile.edit');
        Route::patch('/profile', [ProfileEditorController::class, 'updateSelf'])->name('dashboard.profile.update')->middleware('throttle:10,1');
        Route::post('/profile/items', [CreatorProfileItemController::class, 'storeSelf'])->name('dashboard.profile.items.store')->middleware('throttle:20,1');
        Route::patch('/profile/items/order', [CreatorProfileSectionController::class, 'orderItemsSelf'])->name('dashboard.profile.items.order')->middleware('throttle:30,1');
        Route::patch('/profile/items/{item}', [CreatorProfileItemController::class, 'updateSelf'])->name('dashboard.profile.items.update')->middleware('throttle:20,1');
        Route::delete('/profile/items/{item}', [CreatorProfileItemController::class, 'destroySelf'])->name('dashboard.profile.items.destroy')->middleware('throttle:20,1');
        Route::post('/profile/sections', [CreatorProfileSectionController::class, 'storeSelf'])->name('dashboard.profile.sections.store')->middleware('throttle:10,1');
        Route::patch('/profile/sections/order', [CreatorProfileSectionController::class, 'orderSelf'])->name('dashboard.profile.sections.order')->middleware('throttle:30,1');
        Route::patch('/profile/sections/{section}', [CreatorProfileSectionController::class, 'updateSelf'])->name('dashboard.profile.sections.update')->middleware('throttle:20,1');
        Route::delete('/profile/sections/{section}', [CreatorProfileSectionController::class, 'destroySelf'])->name('dashboard.profile.sections.destroy')->middleware('throttle:10,1');
        Route::middleware('capability:commerce_orders')->group(function (): void {
            Route::get('/orders', [CommerceOrderController::class, 'index'])->name('dashboard.orders.index');
            Route::get('/orders/{number}', [CommerceOrderController::class, 'show'])->where('number', OrderReference::ROUTE)->name('dashboard.orders.show');
            Route::get('/orders/{number}/receipt', [CommerceOrderController::class, 'receipt'])->where('number', OrderReference::ROUTE)->name('dashboard.orders.receipt');
            Route::patch('/orders/{number}/review', [MarketplaceOrderReviewController::class, 'visibility'])->whereUuid('number')
                ->middleware(['capability:marketplace_review', 'throttle:15,1'])->name('dashboard.orders.review.visibility');
        });
        Route::middleware('role:super_admin')->prefix('payment-methods')->name('dashboard.payment-methods.')->group(function (): void {
            Route::get('/', [CommercePaymentMethodController::class, 'index'])->name('index');
            Route::get('/{method}/qr-preview', [CommercePaymentMethodController::class, 'qrPreview'])
                ->whereNumber('method')->name('qr-preview');
            Route::patch('/processing', [CommercePaymentMethodController::class, 'processing'])
                ->middleware('throttle:10,1')->name('processing');
            Route::post('/', [CommercePaymentMethodController::class, 'store'])->middleware('throttle:10,1')->name('store');
            Route::patch('/{method}', [CommercePaymentMethodController::class, 'update'])->whereNumber('method')
                ->middleware('throttle:10,1')->name('update');
        });
        Route::middleware('role:super_admin')->group(function (): void {
            Route::get('/commerce-operations', [CommerceSettlementController::class, 'index'])->name('dashboard.commerce-operations');
            Route::get('/commerce-operations/statement.csv', [CommerceSettlementController::class, 'statement'])
                ->middleware('throttle:10,1')->name('dashboard.commerce-operations.statement');
            Route::post('/commerce-operations/{number}/retry-delivery', [CommercePaymentController::class, 'retryDelivery'])
                ->whereUuid('number')->middleware('throttle:15,1,commerce-delivery-retry:')->name('dashboard.commerce-operations.retry-delivery');
            Route::post('/orders/{number}/stripe-refund', [StripeRefundController::class, 'store'])->whereUuid('number')
                ->middleware('throttle:10,1,commerce-refund-verify:')->name('dashboard.orders.stripe-refund');
            Route::get('/orders/{number}/payments/{payment}/proof', [CommercePaymentController::class, 'proof'])
                ->whereUuid(['number', 'payment'])->name('dashboard.orders.payment.proof');
            Route::patch('/orders/{number}/payments/{payment}', [CommercePaymentController::class, 'review'])
                ->whereUuid(['number', 'payment'])->middleware('throttle:20,1')->name('dashboard.orders.payment.review');
        });
        Route::get('/{type}-manager', [MarketplaceManagerController::class, 'index'])
            ->where('type','project|freelance|service')->name('dashboard.marketplace.index');
        Route::get('/job-manager', [JobManagerController::class, 'index'])->name('dashboard.jobs.index');
        Route::get('/product-manager', [ProductManagerController::class, 'index'])->name('dashboard.products.index');
        Route::get('/marketplace-records/{type}/{publicId}/media/{mediaId}', [MarketplaceActionController::class, 'asset'])
            ->where('type', 'product|project|freelance|service|job')
            ->where(['publicId' => '[0-9]{9}', 'mediaId' => '[0-9]{9}'])->name('dashboard.marketplace.asset');
        Route::patch('/marketplace-records/{type}/{publicId}/status', [MarketplaceActionController::class, 'status'])
            ->where('type', 'product|project|freelance|service|job')->where('publicId', '[0-9]{9}')
            ->middleware(['capability:marketplace_review', 'throttle:15,1'])->name('dashboard.marketplace.status');
        Route::get('/marketplace-owners/{user}/transfer', [UserOwnershipTransferController::class, 'create'])
            ->middleware('capability:marketplace_transfer')->name('dashboard.marketplace.transfer');
        Route::post('/marketplace-owners/{user}/transfer', [UserOwnershipTransferController::class, 'store'])
            ->middleware(['capability:marketplace_transfer', 'throttle:10,1'])->name('dashboard.marketplace.transfer.store');

        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/support-center', [SupportCenterController::class, 'index'])->name('dashboard.support')->middleware('capability:support_center');
        Route::get('/creator-badges', [CreatorBadgeController::class,'index'])->name('dashboard.badges.index');
        Route::post('/creator-badges/grant-everyone', [CreatorBadgeController::class,'grantEveryUser'])
            ->name('dashboard.badges.grant-everyone')->middleware(['capability:badge_awards','throttle:3,1']);
        Route::post('/creator-badges/creators/{creator}/grant-all', [CreatorBadgeController::class,'grantAll'])
            ->name('dashboard.badges.grant-all')->middleware(['capability:badge_awards','throttle:6,1']);
        Route::delete('/creator-badges/creators/{creator}/revoke-all', [CreatorBadgeController::class,'revokeAll'])
            ->name('dashboard.badges.revoke-all')->middleware(['capability:badge_awards','throttle:6,1']);
        Route::post('/creator-badges/creators/{creator}/grant', [CreatorBadgeController::class,'grant'])->name('dashboard.badges.grant')->middleware(['capability:badge_awards','throttle:15,1']);
        Route::delete('/creator-badges/creators/{creator}/badges/{badge}', [CreatorBadgeController::class,'revoke'])->name('dashboard.badges.revoke')->middleware(['capability:badge_awards','throttle:15,1']);
        Route::get('/support-center/{ticket}', [SupportCenterController::class, 'show'])->whereNumber('ticket')->name('dashboard.support.show')->middleware('capability:support_center');
        Route::post('/support-center/{ticket}/reply', [SupportCenterController::class, 'reply'])->whereNumber('ticket')->name('dashboard.support.reply')->middleware('capability:support_center');
        Route::patch('/support-center/{ticket}/status', [SupportCenterController::class, 'status'])->whereNumber('ticket')->name('dashboard.support.status')->middleware('capability:support_center');
        Route::patch('/support-center/{ticket}/assign', [SupportCenterController::class, 'assign'])
            ->whereNumber('ticket')->middleware(['capability:support_center', 'throttle:12,1'])->name('dashboard.support.assign');
        Route::get('/support-center/{ticket}/edit', [SupportCenterController::class, 'edit'])
            ->whereNumber('ticket')->middleware(['role:super_admin,admin','capability:support_center'])->name('dashboard.support.edit');
        Route::patch('/support-center/{ticket}', [SupportCenterController::class, 'update'])
            ->whereNumber('ticket')->middleware(['role:super_admin,admin','capability:support_center','throttle:10,1'])->name('dashboard.support.update');
        Route::delete('/support-center/{ticket}', [SupportCenterController::class, 'destroy'])
            ->whereNumber('ticket')->middleware(['role:super_admin,admin','capability:support_center','throttle:5,1'])->name('dashboard.support.destroy');
        Route::middleware('role:super_admin,admin')->group(function (): void {
            Route::get('/account-verifications', [AccountVerificationController::class,'index'])->name('dashboard.account-verifications.index');
            Route::get('/account-verifications/{user}', [AccountVerificationController::class,'show'])->name('dashboard.account-verifications.show');
            Route::post('/account-verifications/{user}/verify', [AccountVerificationController::class,'verify'])
                ->name('dashboard.account-verifications.verify')->middleware('throttle:8,1');
            Route::post('/account-verifications/{user}/revoke', [AccountVerificationController::class,'revoke'])
                ->name('dashboard.account-verifications.revoke')->middleware('throttle:8,1');
            Route::get('/creator-badges/settings', [CreatorBadgeController::class,'settings'])
                ->name('dashboard.badges.settings');
            Route::patch('/creator-badges/settings', [CreatorBadgeController::class,'displaySettings'])
                ->name('dashboard.badges.display.update')->middleware('throttle:20,1');
            Route::post('/creator-badges/definitions', [CreatorBadgeController::class,'store'])
                ->name('dashboard.badges.store')->middleware('throttle:10,1');
            Route::patch('/creator-badges/{badge}', [CreatorBadgeController::class,'update'])
                ->name('dashboard.badges.update')->middleware('throttle:20,1');
            Route::delete('/creator-badges/{badge}', [CreatorBadgeController::class,'destroy'])
                ->name('dashboard.badges.destroy')->middleware('throttle:10,1');
            Route::get('/file-vault', [ProductVaultReviewController::class, 'index'])->name('dashboard.vault.index');
            Route::patch('/file-vault/{version}', [ProductVaultReviewController::class, 'decide'])->name('dashboard.vault.decide');
            Route::post('/file-vault/{version}/scan', [ProductVaultReviewController::class,'scan'])
                ->name('dashboard.vault.scan')->middleware('throttle:2,1');
            Route::post('/file-vault/{version}/rights', [ProductVaultReviewController::class,'rights'])
                ->name('dashboard.vault.rights')->middleware('throttle:10,1');
            Route::post('/file-vault/{version}/inspect', [ProductVaultReviewController::class, 'inspect'])
                ->name('dashboard.vault.inspect')->middleware('throttle:10,1');
            Route::get('/notification-analytics', [NotificationAnalyticsController::class, 'index'])->name('dashboard.notifications.index');
            Route::get('/service-inquiries', [ServiceManagerController::class, 'index'])->name('dashboard.inquiries.index');
            Route::middleware('role:super_admin')->group(function (): void {
                Route::get('/ai-draft-studio', [AiDraftSettingsController::class,'index'])->name('dashboard.ai-draft.index');
                Route::post('/ai-draft-studio', [AiDraftSettingsController::class,'save'])
                    ->name('dashboard.ai-draft.save')->middleware('throttle:6,1');
                Route::post('/ai-draft-studio/test', [AiDraftSettingsController::class,'test'])
                    ->name('dashboard.ai-draft.test')->middleware('throttle:2,1');
                Route::patch('/ai-draft-studio/status', [AiDraftSettingsController::class,'status'])
                    ->name('dashboard.ai-draft.status')->middleware('throttle:6,1');
                Route::delete('/ai-draft-studio', [AiDraftSettingsController::class,'disconnect'])
                    ->name('dashboard.ai-draft.disconnect')->middleware('throttle:3,1');
                Route::get('/bot-protection', [TurnstileProtectionController::class,'index'])->name('dashboard.turnstile.index');
                Route::post('/bot-protection/waf/connect', [\App\Http\Controllers\Dashboard\CloudflareWafController::class,'connect'])->name('dashboard.turnstile.waf.connect')->middleware('throttle:3,1');
                Route::post('/bot-protection/waf/refresh', [\App\Http\Controllers\Dashboard\CloudflareWafController::class,'refresh'])->name('dashboard.turnstile.waf.refresh')->middleware('throttle:2,1');
                Route::delete('/bot-protection/waf', [\App\Http\Controllers\Dashboard\CloudflareWafController::class,'disconnect'])->name('dashboard.turnstile.waf.disconnect')->middleware('throttle:3,1');
                Route::patch('/bot-protection/policy', [TurnstileProtectionController::class,'policy'])->name('dashboard.turnstile.policy')->middleware('throttle:8,1');
                Route::post('/bot-protection/configure', [TurnstileProtectionController::class,'configure'])->name('dashboard.turnstile.configure')->middleware('throttle:5,1');
                Route::post('/bot-protection/test', [TurnstileProtectionController::class,'verify'])->name('dashboard.turnstile.verify')->middleware('throttle:8,1');
                Route::patch('/bot-protection/status', [TurnstileProtectionController::class,'status'])->name('dashboard.turnstile.status')->middleware('throttle:8,1');
                Route::delete('/bot-protection', [TurnstileProtectionController::class,'destroy'])->name('dashboard.turnstile.destroy')->middleware('throttle:5,1');
            });
            Route::get('/appearance', [SiteSettingsController::class, 'appearance'])->name('dashboard.appearance');
            Route::patch('/appearance', [SiteSettingsController::class, 'updateAppearance'])->name('dashboard.appearance.update');
            Route::prefix('system-configuration')->middleware('role:super_admin')->group(function (): void {
                Route::prefix('email-templates')->name('dashboard.email-templates.')->group(function (): void {
                    Route::get('/', [EmailTemplateController::class, 'index'])->name('index');
                    Route::post('/delivery/{delivery}/retry', [EmailTemplateController::class, 'retry'])->whereNumber('delivery')
                        ->middleware('throttle:8,1,email-delivery-retry:')->name('retry');
                    Route::get('/{event}/edit', [EmailTemplateController::class, 'edit'])->name('edit');
                    Route::post('/{event}/preview', [EmailTemplateController::class, 'previewDraft'])->middleware('throttle:20,1,email-template-preview:')->name('preview-draft');
                    Route::get('/{event}/preview', [EmailTemplateController::class, 'preview'])->name('preview');
                    Route::post('/{event}/test', [EmailTemplateController::class, 'test'])->middleware('throttle:4,1,email-template-test:')->name('test');
                    Route::put('/{event}', [EmailTemplateController::class, 'update'])->middleware('throttle:15,1,email-template-update:')->name('update');
                    Route::patch('/{event}', [EmailTemplateController::class, 'status'])->middleware('throttle:20,1,email-template-status:')->name('status');
                    Route::delete('/{event}', [EmailTemplateController::class, 'destroy'])->middleware('throttle:8,1,email-template-delete:')->name('destroy');
                });
                Route::prefix('email-campaigns')->name('dashboard.email-campaigns.')->group(function (): void {
                    Route::get('/', [EmailCampaignController::class, 'index'])->name('index');
                    Route::post('/', [EmailCampaignController::class, 'store'])->middleware('throttle:10,1,email-campaign-save:')->name('store');
                    Route::post('/{campaign}/queue', [EmailCampaignController::class, 'queue'])->whereNumber('campaign')
                        ->middleware('throttle:4,1,email-campaign-queue:')->name('queue');
                    Route::delete('/{campaign}', [EmailCampaignController::class, 'destroy'])->whereNumber('campaign')
                        ->middleware('throttle:8,1,email-campaign-delete:')->name('destroy');
                });
                Route::get('/security', [SystemSecurityController::class, 'index'])->name('dashboard.system-security.index');
                Route::patch('/security/{control}', [SystemSecurityController::class, 'update'])
                    ->middleware('throttle:15,1,system-security:')->name('dashboard.system-security.update');
                Route::get('/social-auth', [SocialAuthSettingsController::class, 'index'])->name('dashboard.social-auth.index');
                Route::put('/social-auth/{provider}', [SocialAuthSettingsController::class, 'configure'])
                    ->middleware('throttle:10,1,social-configure:')->name('dashboard.social-auth.configure');
                Route::patch('/social-auth/{provider}', [SocialAuthSettingsController::class, 'status'])
                    ->middleware('throttle:15,1,social-status:')->name('dashboard.social-auth.status');
            });
            Route::get('/system-settings', [SiteSettingsController::class, 'system'])->name('dashboard.system-settings');
            Route::middleware('role:super_admin')->prefix('system-settings/smtp')->name('dashboard.smtp.')->group(function (): void {
                Route::get('/', [SmtpSettingsController::class, 'index'])->name('index');
                Route::put('/', [SmtpSettingsController::class, 'save'])->name('save')->middleware('throttle:10,1');
                Route::post('/test', [SmtpSettingsController::class, 'testDelivery'])->name('test')->middleware('throttle:5,1');
                Route::post('/activate', [SmtpSettingsController::class, 'activate'])->name('activate')->middleware('throttle:10,1');
                Route::delete('/active', [SmtpSettingsController::class, 'disable'])->name('disable')->middleware('throttle:10,1');
            });
            Route::patch('/system-settings', [SiteSettingsController::class, 'updateSystem'])->name('dashboard.system-settings.update');
            Route::get('/site-identity', [SiteSettingsController::class, 'identity'])->name('dashboard.site-identity');
            Route::patch('/site-identity', [SiteSettingsController::class, 'updateIdentity'])->name('dashboard.site-identity.update')->middleware('throttle:30,1');
            Route::post('/site-identity/assets', [SiteBrandingController::class, 'upload'])->name('dashboard.site-identity.assets.store')->middleware('throttle:10,1');
            Route::delete('/site-identity/assets/{slot}', [SiteBrandingController::class, 'destroy'])->name('dashboard.site-identity.assets.destroy')->middleware('throttle:10,1');
            Route::get('/seo-settings', [SiteSettingsController::class, 'seo'])->name('dashboard.seo-settings');
            Route::patch('/seo-settings', [SiteSettingsController::class, 'updateSeo'])->name('dashboard.seo-settings.update')->middleware('throttle:20,1');
            Route::post('/seo-settings/pages', [SiteSeoController::class, 'store'])->name('dashboard.seo.pages.store')->middleware('throttle:10,1');
            Route::patch('/seo-settings/pages/{page}', [SiteSeoController::class, 'update'])->name('dashboard.seo.pages.update')->middleware('throttle:20,1');
            Route::delete('/seo-settings/pages/{page}', [SiteSeoController::class, 'destroy'])->name('dashboard.seo.pages.destroy')->middleware('throttle:10,1');
            Route::post('/seo-settings/redirects', [SeoManagerController::class, 'saveRedirect'])->name('dashboard.seo.redirects.store')->middleware('throttle:10,1');
            Route::delete('/seo-settings/redirects', [SeoManagerController::class, 'deleteRedirect'])->name('dashboard.seo.redirects.destroy')->middleware('throttle:10,1');
            Route::post('/seo-settings/console/inspect', [SeoManagerController::class, 'inspect'])->name('dashboard.seo.console.inspect')->middleware('throttle:5,1');
            Route::get('/footer-social', [SiteSocialController::class, 'index'])->name('dashboard.social.index');
            Route::post('/footer-social', [SiteSocialController::class, 'store'])->name('dashboard.social.store')->middleware('throttle:10,1');
            Route::patch('/footer-social/{link}', [SiteSocialController::class, 'update'])->name('dashboard.social.update')->middleware('throttle:20,1');
            Route::delete('/footer-social/{link}', [SiteSocialController::class, 'destroy'])->name('dashboard.social.destroy')->middleware('throttle:10,1');
            Route::get('/language-manager', [SiteLanguageController::class, 'index'])->name('dashboard.languages.index');
            Route::post('/language-manager', [SiteLanguageController::class, 'store'])->name('dashboard.languages.store')->middleware('throttle:10,1');
            Route::patch('/language-manager/{language}', [SiteLanguageController::class, 'update'])->name('dashboard.languages.update')->middleware('throttle:20,1');
            Route::delete('/language-manager/{language}', [SiteLanguageController::class, 'destroy'])->name('dashboard.languages.destroy')->middleware('throttle:5,1');
            Route::patch('/language-manager/{language}/terms', [SiteLanguageController::class, 'translate'])->name('dashboard.languages.translate')->middleware('throttle:30,1');
            Route::get('/typography', [SiteTypographyController::class, 'index'])->name('dashboard.typography.index');
            Route::post('/typography', [SiteTypographyController::class, 'store'])->name('dashboard.typography.store')->middleware('throttle:10,1');
            Route::patch('/typography/{rule}', [SiteTypographyController::class, 'update'])->name('dashboard.typography.update')->middleware('throttle:20,1');
            Route::delete('/typography/{rule}', [SiteTypographyController::class, 'destroy'])->name('dashboard.typography.destroy')->middleware('throttle:10,1');
            Route::get('/category-manager', [CategoryManagerController::class, 'index'])->name('dashboard.categories.index');
            Route::post('/category-manager', [CategoryManagerController::class, 'store'])->name('dashboard.categories.store');
            Route::patch('/category-manager/{category}', [CategoryManagerController::class, 'update'])->name('dashboard.categories.update');
            Route::patch('/card-features/listings/{listing}', [MarketplaceCardFeaturesController::class,'listing'])
                ->name('dashboard.card-features.listing')->middleware('throttle:15,1');
            Route::patch('/card-features/jobs/{job}', [MarketplaceCardFeaturesController::class,'job'])
                ->name('dashboard.card-features.job')->middleware('throttle:15,1');
            Route::get('/contract-manager', [ContractOversightController::class,'index'])->name('dashboard.contracts.index');
            Route::get('/contract-disputes', [ContractOversightController::class,'disputes'])->name('dashboard.contracts.disputes');
            Route::get('/contract-disputes/{dispute}', [ContractOversightController::class,'inspect'])->name('dashboard.contracts.inspect');
            Route::patch('/contract-disputes/{dispute}', [ContractOversightController::class,'decide'])->name('dashboard.contracts.decide');
            Route::patch('/job-manager/{job}', [JobManagerController::class, 'decide'])->name('dashboard.jobs.decide')->middleware('capability:marketplace_review');
            Route::patch('/product-manager/{product}', [ProductManagerController::class, 'decide'])->name('dashboard.products.decide')->middleware('capability:marketplace_review');
            Route::get('/license-manager', [LicenseManagerController::class, 'index'])->name('dashboard.licenses.index');
            Route::post('/license-manager', [LicenseManagerController::class, 'store'])->name('dashboard.licenses.store');
            Route::patch('/license-manager/{license}', [LicenseManagerController::class, 'update'])->name('dashboard.licenses.update');
            Route::post('/license-manager/issue', [IssuedLicenseController::class,'issue'])
                ->name('dashboard.licenses.issue')->middleware('throttle:5,1');
            Route::patch('/license-manager/issued/{license}/status', [IssuedLicenseController::class,'status'])
                ->name('dashboard.licenses.issued.status')->middleware('throttle:10,1');
            Route::patch('/license-manager/issued/{license}/upgrade', [IssuedLicenseController::class,'upgrade'])
                ->name('dashboard.licenses.issued.upgrade')->middleware('throttle:5,1');
            Route::patch('/license-manager/issued/{license}/domain', [IssuedLicenseController::class,'changeDomain'])
                ->name('dashboard.licenses.issued.domain')->middleware('throttle:10,1');
            Route::post('/license-manager/issued/{license}/rotate', [IssuedLicenseController::class,'rotate'])
                ->name('dashboard.licenses.issued.rotate')->middleware('throttle:5,1');
            Route::post('/license-manager/support-renewals/{renewal}/review', [ProductSupportController::class,'review'])
                ->name('dashboard.licenses.support.review')->middleware('throttle:6,1');
            Route::middleware('role:super_admin')->group(function (): void {
                Route::get('/cloud-storage', [CloudStorageController::class, 'index'])->name('dashboard.cloud-storage.index');
                Route::post('/cloud-storage/verify', [CloudStorageController::class, 'save'])->name('dashboard.cloud-storage.verify')->middleware('throttle:4,1');
                Route::patch('/cloud-storage/mode', [CloudStorageController::class, 'mode'])->name('dashboard.cloud-storage.mode')->middleware('throttle:6,1');
                Route::delete('/cloud-storage', [CloudStorageController::class, 'destroy'])->name('dashboard.cloud-storage.destroy')->middleware('throttle:3,1');
            });
            Route::get('/media-library', [MediaLibraryController::class, 'index'])->name('dashboard.media.index');
            Route::get('/player-settings', [VideoPlayerSettingsController::class, 'show'])->name('dashboard.player-settings');
            Route::patch('/player-settings', [VideoPlayerSettingsController::class, 'update'])
                ->name('dashboard.player-settings.update')->middleware('throttle:20,1');
            Route::post('/media-library', [MediaLibraryController::class, 'store'])->name('dashboard.media.store')->middleware('throttle:10,1');
            Route::patch('/media-library/{asset}', [MediaLibraryController::class, 'update'])->name('dashboard.media.update');
            Route::delete('/media-library/{asset}', [MediaLibraryController::class, 'destroy'])->name('dashboard.media.destroy');
            Route::patch('/media-library/{asset}/review', [MediaLibraryController::class, 'review'])->name('dashboard.media.review');
            Route::get('/page-manager', [ContentManagerController::class, 'pages'])->name('dashboard.pages');
            Route::post('/page-manager', [ContentManagerController::class, 'storePage'])->name('dashboard.pages.store');
            Route::patch('/page-manager/{entry}', [ContentManagerController::class, 'updatePage'])->name('dashboard.pages.update');
            Route::get('/post-manager', [PostManagerController::class, 'index'])->name('dashboard.posts');
            Route::post('/post-manager/featured-upload', [MediaLibraryController::class, 'store'])->name('dashboard.posts.media.store')->middleware('throttle:10,1');
            Route::get('/post-manager/create', [PostManagerController::class, 'create'])->name('dashboard.posts.create');
            Route::get('/post-manager/{entry}/edit', [PostManagerController::class, 'edit'])->name('dashboard.posts.edit');
            Route::get('/post-manager/{entry}/preview', [PostManagerController::class, 'preview'])->name('dashboard.posts.preview');
            Route::post('/post-manager', [PostManagerController::class, 'store'])->name('dashboard.posts.store')->middleware('throttle:12,1');
            Route::patch('/post-manager/{entry}', [PostManagerController::class, 'update'])->name('dashboard.posts.update')->middleware('throttle:20,1');
            Route::delete('/post-manager/{entry}', [PostManagerController::class, 'destroy'])->name('dashboard.posts.destroy')->middleware('throttle:5,1');
            Route::get('/knowledge-base', [KnowledgeBaseManagerController::class, 'index'])->name('dashboard.knowledge.index');
            Route::get('/knowledge-base/create', [KnowledgeBaseManagerController::class, 'create'])->name('dashboard.knowledge.create');
            Route::get('/knowledge-base/{article}/edit', [KnowledgeBaseManagerController::class, 'edit'])->name('dashboard.knowledge.edit');
            Route::get('/knowledge-base/{article}/preview', [KnowledgeBaseManagerController::class, 'preview'])->name('dashboard.knowledge.preview');
            Route::post('/knowledge-base', [KnowledgeBaseManagerController::class, 'store'])->name('dashboard.knowledge.store')->middleware('throttle:10,1');
            Route::patch('/knowledge-base/{article}', [KnowledgeBaseManagerController::class, 'update'])->name('dashboard.knowledge.update')->middleware('throttle:10,1');
            Route::post('/knowledge-base/starter-drafts', [KnowledgeBaseManagerController::class, 'seed'])->name('dashboard.knowledge.seed')->middleware('throttle:3,1');
            Route::post('/knowledge-base/additional-drafts', [KnowledgeBaseManagerController::class, 'additionalDrafts'])->name('dashboard.knowledge.additional-drafts')->middleware('throttle:3,1');
            Route::get('/policy-center', [PolicyManagerController::class, 'index'])->name('dashboard.policies');
            Route::get('/policy-center/create', [PolicyManagerController::class, 'create'])->name('dashboard.policies.create');
            Route::get('/policy-center/{policy}/edit', [PolicyManagerController::class, 'edit'])->name('dashboard.policies.edit');
            Route::get('/policy-center/{policy}/preview', [PolicyManagerController::class, 'preview'])->name('dashboard.policies.preview');
            Route::post('/policy-center', [PolicyManagerController::class, 'store'])->name('dashboard.policies.store');
            Route::post('/policy-center/legal-drafts', [PolicyManagerController::class, 'seedLegalDrafts'])->name('dashboard.policies.legal-drafts')->middleware('throttle:3,1');
            Route::post('/policy-center/supplemental-drafts', [PolicyManagerController::class, 'seedSupplementalDrafts'])->name('dashboard.policies.supplemental-drafts')->middleware('throttle:3,1');
            Route::patch('/policy-center/{policy}', [PolicyManagerController::class, 'update'])->name('dashboard.policies.update');
            Route::get('/creator-applications', [CreatorReviewController::class, 'index'])->name('dashboard.creator-applications');
            Route::patch('/creator-applications/{application}', [CreatorReviewController::class, 'decide'])->name('dashboard.creator-applications.decide');
            Route::get('/review-queue', [ReviewQueueController::class, 'index'])->name('dashboard.reviews')->middleware('capability:marketplace_review');
            Route::patch('/review-queue/{listing}', [ReviewQueueController::class, 'decide'])->name('dashboard.reviews.update')->middleware('capability:marketplace_review');
        });
        Route::middleware('role:super_admin')->group(function (): void {
            Route::get('/preview-content', [PreviewVisibilityController::class, 'index'])->name('dashboard.preview-visibility.index');
            Route::patch('/preview-content/{kind}/{publicId}/withdraw', [PreviewVisibilityController::class, 'withdraw'])
                ->where('kind', 'listing|job')->where('publicId', '[0-9]{9}')
                ->middleware('throttle:4,1')->name('dashboard.preview-visibility.withdraw');
            Route::patch('/preview-content/{kind}/{publicId}/restore', [PreviewVisibilityController::class, 'restore'])
                ->where('kind', 'listing|job')->where('publicId', '[0-9]{9}')
                ->middleware('throttle:4,1')->name('dashboard.preview-visibility.restore');
            Route::get('/privacy-requests', [PrivacyRequestManagerController::class,'index'])->name('dashboard.privacy.index');
            Route::get('/privacy-requests/{privacyRequest}', [PrivacyRequestManagerController::class,'inspect'])
                ->name('dashboard.privacy.inspect')->where('privacyRequest','[0-9]{9}');
            Route::patch('/privacy-requests/{privacyRequest}', [PrivacyRequestManagerController::class,'update'])
                ->name('dashboard.privacy.update')->where('privacyRequest','[0-9]{9}');
            Route::get('/compliance-register', [ComplianceRegisterController::class,'index'])->name('dashboard.compliance.index');
            Route::get('/entitlements', [ProductEntitlementController::class, 'index'])->name('dashboard.entitlements.index');
            Route::post('/entitlements', [ProductEntitlementController::class, 'grant'])
                ->name('dashboard.entitlements.grant')->middleware('throttle:6,1');
            Route::patch('/entitlements/{entitlement}/revoke', [ProductEntitlementController::class, 'revoke'])
                ->name('dashboard.entitlements.revoke');
            Route::get('/feature-manager', [FeatureManagerController::class, 'index'])->name('dashboard.features');
            Route::patch('/feature-manager/{feature}', [FeatureManagerController::class, 'update'])->name('dashboard.features.update')->middleware('throttle:8,1');
            Route::post('/feature-manager/{feature}/schedule', [FeatureManagerController::class, 'schedule'])->name('dashboard.features.schedule')->middleware('throttle:6,1');
            Route::patch('/feature-manager/schedules/{schedule}/cancel', [FeatureManagerController::class, 'cancel'])->name('dashboard.features.cancel')->middleware('throttle:6,1');
            Route::post('/feature-manager/changes/{change}/rollback', [FeatureManagerController::class, 'rollback'])->name('dashboard.features.rollback')->middleware('throttle:6,1');
            Route::get('/user-manager', [UserManagerController::class,'index'])->name('dashboard.users');
            Route::get('/user-manager/create', [UserManagerController::class,'create'])->name('dashboard.users.create');
            Route::post('/user-manager', [UserManagerController::class,'store'])->name('dashboard.users.store')->middleware('throttle:10,1');
            Route::get('/user-manager/{user}', [UserManagerController::class,'show'])->name('dashboard.users.show');
            Route::get('/user-manager/{user}/edit', [UserManagerController::class,'edit'])->name('dashboard.users.edit');
            Route::get('/user-manager/{user}/profile', [ProfileEditorController::class,'editAdmin'])->name('dashboard.users.profile.edit');
            Route::patch('/user-manager/{user}/profile', [ProfileEditorController::class,'updateAdmin'])->name('dashboard.users.profile.update')->middleware('throttle:10,1');
            Route::post('/user-manager/{user}/profile/items', [CreatorProfileItemController::class,'storeAdmin'])->name('dashboard.users.profile.items.store')->middleware('throttle:20,1');
            Route::patch('/user-manager/{user}/profile/items/order', [CreatorProfileSectionController::class,'orderItemsAdmin'])->name('dashboard.users.profile.items.order')->middleware('throttle:30,1');
            Route::patch('/user-manager/{user}/profile/items/{item}', [CreatorProfileItemController::class,'updateAdmin'])->name('dashboard.users.profile.items.update')->middleware('throttle:20,1');
            Route::delete('/user-manager/{user}/profile/items/{item}', [CreatorProfileItemController::class,'destroyAdmin'])->name('dashboard.users.profile.items.destroy')->middleware('throttle:20,1');
            Route::post('/user-manager/{user}/profile/sections', [CreatorProfileSectionController::class,'storeAdmin'])->name('dashboard.users.profile.sections.store')->middleware('throttle:10,1');
            Route::patch('/user-manager/{user}/profile/sections/order', [CreatorProfileSectionController::class,'orderAdmin'])->name('dashboard.users.profile.sections.order')->middleware('throttle:30,1');
            Route::patch('/user-manager/{user}/profile/sections/{section}', [CreatorProfileSectionController::class,'updateAdmin'])->name('dashboard.users.profile.sections.update')->middleware('throttle:20,1');
            Route::delete('/user-manager/{user}/profile/sections/{section}', [CreatorProfileSectionController::class,'destroyAdmin'])->name('dashboard.users.profile.sections.destroy')->middleware('throttle:10,1');
            Route::patch('/user-manager/{user}', [UserManagerController::class,'update'])->name('dashboard.users.update')->middleware('throttle:20,1');
            Route::delete('/user-manager/{user}', [UserManagerController::class,'archive'])->name('dashboard.users.archive')->middleware('throttle:5,1');
            Route::post('/user-manager/{user}/restore', [UserManagerController::class,'restore'])->name('dashboard.users.restore')->middleware('throttle:5,1');
            Route::get('/user-manager/{user}/transfer', [UserOwnershipTransferController::class,'create'])->name('dashboard.users.transfer');
            Route::post('/user-manager/{user}/transfer', [UserOwnershipTransferController::class,'store'])->name('dashboard.users.transfer.store')->middleware('throttle:10,1');
        });
    });
});

Route::get('/{content}', [ContentController::class, 'show'])->where('content', '[0-9]{9}_[a-z0-9-]+')->name('content.show');


// Localized counterparts of the existing web routes keep legacy URLs valid.
// Use literal prefixes (rather than a {locale} route parameter) so existing
// controller method arguments, model bindings and signed download IDs remain
// unchanged. Route names are unique and preserve the original authorization,
// throttling and parameter constraints.
$unprefixedWebRoutes = Route::getRoutes()->getRoutes();
foreach (\App\Http\Middleware\SetLocale::SUPPORTED as $languageCode) {
    foreach ($unprefixedWebRoutes as $originalRoute) {
        $name = $originalRoute->getName();
        if ($name === null || str_starts_with($name, 'localized.')) {
            continue;
        }
        $action = $originalRoute->getAction('uses');
        if ($action === null) {
            continue;
        }
        $methods = array_values(array_diff($originalRoute->methods(), ['HEAD']));
        $path = trim($originalRoute->uri(), '/');
        $localizedRoute = Route::match(
            $methods,
            '/'.$languageCode.($path === '' ? '' : '/'.$path),
            $action
        )->middleware($originalRoute->gatherMiddleware())
            ->name('localized.'.$languageCode.'.'.$name);
        if ($originalRoute->locksFor() !== null) {
            $localizedRoute->block($originalRoute->locksFor(), $originalRoute->waitsFor());
        }
        foreach ($originalRoute->wheres as $parameter => $constraint) {
            $localizedRoute->where($parameter, $constraint);
        }
    }
}

// Crawl discovery endpoints are site-wide rather than language-prefixed.
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');

// Only unmatched GET requests may use managed legacy redirects; all other URLs remain 404.
Route::fallback([SeoController::class, 'missing']);


