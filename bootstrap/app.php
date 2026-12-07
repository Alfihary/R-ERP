<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\Config;
use App\Core\Env;
use App\Core\ErrorHandler;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;
use App\Domain\Audit\AuditService;
use App\Domain\Auth\AuthService;
use App\Domain\Catalogs\CatalogService;
use App\Domain\Catalogs\ClassificationService;
use App\Domain\Catalogs\ExchangeRateService;
use App\Domain\Catalogs\SatCatalogService;
use App\Domain\Configuration\CompanyService;
use App\Domain\Configuration\WarehouseService;
use App\Domain\Credentials\CredentialQrService;
use App\Domain\Credentials\CredentialService;
use App\Domain\Credentials\CredentialTokenService;
use App\Domain\Credentials\CredentialVerificationService;
use App\Domain\Folios\FolioService;
use App\Domain\Inventory\InventoryService;
use App\Domain\Inventory\InventoryTransferService;
use App\Domain\Mail\MailConfigurationService;
use App\Domain\Mail\MailOutboxActionService;
use App\Domain\Mail\ProductTicketEmailTemplatePayloadBuilder;
use App\Domain\Mail\ProductTicketEmailTemplateRenderer;
use App\Domain\Navigation\SidebarNavigationService;
use App\Domain\Pricing\PriceListService;
use App\Domain\Pricing\ProductPriceService;
use App\Domain\Profile\ProfileService;
use App\Domain\Products\ProductImageService;
use App\Domain\Products\ProductCreateCore;
use App\Domain\Products\ProductHistoryService;
use App\Domain\Products\History\ProductHistoryMapper;
use App\Domain\Products\History\ProductHistoryPresenter;
use App\Domain\Products\ProductService;
use App\Domain\Products\ProductSimilarService;
use App\Domain\Products\ProductFamilyService;
use App\Domain\Products\ProductAttributeService;
use App\Domain\Products\ProductVariantService;
use App\Domain\Products\ProductKitService;
use App\Domain\Security\PermissionService;
use App\Domain\Scope\ScopeContextService;
use App\Domain\Scope\UserScopeService;
use App\Domain\Tickets\ProductRequestTicketService;
use App\Domain\Tickets\ResponsibleRecipientResolver;
use App\Domain\Tickets\ProductTicketEmailNotificationService;
use App\Domain\Tickets\ProductTicketEmailOutboxService;
use App\Domain\Vcards\VcardPrivacyService;
use App\Domain\Vcards\VcardProductService;
use App\Domain\Vcards\VcardQrService;
use App\Domain\Vcards\VcardService;
use App\Domain\Vcards\VcardVcfService;
use App\Domain\Users\UserReadService;
use App\Http\Middlewares\CsrfMiddleware;
use App\Http\Middlewares\ErrorHandlingMiddleware;
use App\Http\Middlewares\SecurityHeadersMiddleware;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ClassificationController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CredentialController;
use App\Http\Controllers\ExchangeRateController;
use App\Http\Controllers\FolioSeriesController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InventoryTransferController;
use App\Http\Controllers\MailConfigurationController;
use App\Http\Controllers\MailOutboxController;
use App\Http\Controllers\PriceListController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProductPriceController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductHistoryController;
use App\Http\Controllers\ProductHistoryPageController;
use App\Http\Controllers\ProductSimilarController;
use App\Http\Controllers\ProductFamilyController;
use App\Http\Controllers\ProductAttributeController;
use App\Http\Controllers\ProductVariantController;
use App\Http\Controllers\ProductKitController;
use App\Http\Controllers\ProductRequestTicketController;
use App\Http\Controllers\PublicCredentialController;
use App\Http\Controllers\PublicVcardController;
use App\Http\Controllers\SatCatalogController;
use App\Http\Controllers\WarehouseController;
use App\Support\Security\CsrfTokenService;
use App\Infrastructure\Database\ConnectionProvider;
use App\Infrastructure\Database\ReadConnectionProvider;
use App\Infrastructure\Database\WriteConnectionProvider;
use App\Infrastructure\Repositories\AuditRepository;
use App\Infrastructure\Repositories\AuditQueryRepository;
use App\Infrastructure\Repositories\PermissionRepository;
use App\Infrastructure\Repositories\CatalogRepository;
use App\Infrastructure\Repositories\ClassificationRepository;
use App\Infrastructure\Repositories\CompanyRepository;
use App\Infrastructure\Repositories\ExchangeRateRepository;
use App\Infrastructure\Repositories\FolioRepository;
use App\Infrastructure\Repositories\FolioSeriesRepository;
use App\Infrastructure\Repositories\InventoryQueryRepository;
use App\Infrastructure\Repositories\InventoryIdempotencyRepository;
use App\Infrastructure\Repositories\InventoryRepository;
use App\Infrastructure\Repositories\MailConfigurationRepository;
use App\Infrastructure\Repositories\MailOutboxQueryRepository;
use App\Infrastructure\Repositories\MailOutboxActionRepository;
use App\Infrastructure\Repositories\PriceListRepository;
use App\Infrastructure\Repositories\ProductRepository;
use App\Infrastructure\Repositories\ProductHistoryQueryRepository;
use App\Infrastructure\Repositories\ProductSimilarRepository;
use App\Infrastructure\Repositories\ProductFamilyRepository;
use App\Infrastructure\Repositories\ProductAttributeRepository;
use App\Infrastructure\Repositories\ProductVariantRepository;
use App\Infrastructure\Repositories\ProductKitRepository;
use App\Infrastructure\Repositories\ProductDocumentRepository;
use App\Infrastructure\Repositories\ProductPriceHistoryRepository;
use App\Infrastructure\Repositories\ProductPriceRepository;
use App\Infrastructure\Repositories\ProductRequestTicketRepository;
use App\Infrastructure\Repositories\ResponsibleRecipientRepository;
use App\Infrastructure\Repositories\ProductTicketEmailOutboxRepository;
use App\Infrastructure\Repositories\ProfileRepository;
use App\Infrastructure\Repositories\SatCatalogRepository;
use App\Infrastructure\Repositories\ScopeRepository;
use App\Infrastructure\Repositories\UserPhotoRepository;
use App\Infrastructure\Repositories\UserCredentialRepository;
use App\Infrastructure\Repositories\CredentialTokenRepository;
use App\Infrastructure\Repositories\UserRepository;
use App\Infrastructure\Repositories\UserVcardRepository;
use App\Infrastructure\Repositories\VcardPrivacyRepository;
use App\Infrastructure\Repositories\VcardProductRepository;
use App\Infrastructure\Repositories\WarehouseRepository;
use App\Infrastructure\Storage\UserPhotoStorage;

if (!defined('BASE_PATH')) {
    throw new RuntimeException('BASE_PATH must be defined before bootstrapping the application.');
}

require BASE_PATH . '/bootstrap/autoload.php';

require BASE_PATH . '/app/Support/Security/helpers.php';

Env::load(BASE_PATH . '/.env');

$paths = require BASE_PATH . '/config/paths.php';

foreach ($paths as $constant => $path) {
    if (!defined($constant)) {
        define($constant, $path);
    }
}

$config = new Config([
    'app' => require CONFIG_PATH . '/app.php',
    'auth' => require CONFIG_PATH . '/auth.php',
    'database' => require CONFIG_PATH . '/database.php',
    'paths' => $paths,
    'security' => require CONFIG_PATH . '/security.php',
    'session' => require CONFIG_PATH . '/session.php',
]);

$timezone = (string) $config->get('app.timezone', 'UTC');
new DateTimeZone($timezone);
date_default_timezone_set($timezone);

$environment = strtolower((string) $config->get('app.env', 'production'));
$debug = $environment !== 'production' && (bool) $config->get('app.debug', false);

ini_set('display_errors', $debug ? '1' : '0');
ini_set('display_startup_errors', $debug ? '1' : '0');

$sessionConfig = $config->get('session', []);

if (!is_array($sessionConfig)) {
    throw new RuntimeException('Session configuration must be an array.');
}

$session = new Session($sessionConfig);
$session->start();

$csrfTtl = (int) $config->get('security.csrf_ttl_seconds', 7200);
$csrf = new CsrfTokenService($session, $csrfTtl);
$errorHandler = new ErrorHandler($debug);
$databaseConfig = $config->get('database', []);

if (!is_array($databaseConfig)) {
    throw new RuntimeException('Database configuration must be an array.');
}

$connection = new ConnectionProvider($databaseConfig);
$readConnectionProvider = new ReadConnectionProvider($databaseConfig);
$writeConnectionProvider = new WriteConnectionProvider($databaseConfig);
$auditRepository = new AuditRepository($connection, $writeConnectionProvider);
$audit = new AuditService($auditRepository);
$auth = new AuthService(new UserRepository($connection, $writeConnectionProvider), $session, $audit);
$permissions = new PermissionService(new PermissionRepository($connection));
$sidebarNavigation = new SidebarNavigationService($permissions);
View::setSidebarNavigation($sidebarNavigation);
$catalogs = new CatalogService(new CatalogRepository($connection));
$classifications = new ClassificationService(
    new ClassificationRepository($connection, $writeConnectionProvider)
);
$exchangeRates = new ExchangeRateService(
    new ExchangeRateRepository($connection, $writeConnectionProvider)
);
$satCatalogs = new SatCatalogService(new SatCatalogRepository($connection));
$companyRepository = new CompanyRepository($connection);
$warehouseRepository = new WarehouseRepository($connection);
$folioSeriesRepository = new FolioSeriesRepository($connection, $writeConnectionProvider);
$folioService = new FolioService(new FolioRepository($connection, $writeConnectionProvider));
$companies = new CompanyService($companyRepository);
$warehouses = new WarehouseService($warehouseRepository);
$credentials = new CredentialService(
    new UserCredentialRepository($connection, $writeConnectionProvider)
);
$credentialTokenRepository = new CredentialTokenRepository($connection, $writeConnectionProvider);
$credentialTokens = new CredentialTokenService(
    $credentials,
    $credentialTokenRepository,
    $audit
);
$credentialQr = new CredentialQrService();
$credentialVerification = new CredentialVerificationService(
    $connection,
    $audit
);
$productRepository = new ProductRepository($connection, $writeConnectionProvider);
$productDocuments = new ProductDocumentRepository($connection, $writeConnectionProvider);
$profiles = new ProfileService(
    new ProfileRepository($connection, $writeConnectionProvider),
    new UserPhotoRepository($connection, $writeConnectionProvider),
    $credentialTokenRepository,
    $audit,
    $auth
);
$userPhotoStorage = new UserPhotoStorage(
    (string) $config->get('paths.STORAGE_PATH', STORAGE_PATH)
);
$vcardPrivacyRepository = new VcardPrivacyRepository($connection, $writeConnectionProvider);
$vcardPrivacy = new VcardPrivacyService($vcardPrivacyRepository);
$vcards = new VcardService(
    new UserVcardRepository($connection, $writeConnectionProvider),
    $vcardPrivacyRepository,
    $vcardPrivacy
);
$vcardVcf = new VcardVcfService();
$vcardQr = new VcardQrService();
$vcardProducts = new VcardProductService(
    new VcardProductRepository($connection, $writeConnectionProvider),
    $vcards
);
$productPrices = new ProductPriceService(
    new ProductPriceRepository($connection, $writeConnectionProvider),
    new PriceListRepository($connection, $writeConnectionProvider),
    new ProductPriceHistoryRepository($connection, $writeConnectionProvider)
);
$priceLists = new PriceListService(new PriceListRepository($connection, $writeConnectionProvider));
$productKitRepository = new ProductKitRepository($connection, $writeConnectionProvider);
$products = new ProductService(
    $productRepository,
    $audit,
    $productPrices,
    new ProductCreateCore($productRepository),
    $productKitRepository,
);
$productHistoryRegistry = require BASE_PATH . '/config/products_history.php';
$productHistoryEvents = is_array($productHistoryRegistry['events'] ?? null)
    ? $productHistoryRegistry['events']
    : throw new RuntimeException('Product history events registry is invalid.');
$productHistoryRepository = new ProductHistoryQueryRepository(
    $connection,
    $productHistoryEvents
);
$productHistoryPresenter = new ProductHistoryPresenter(
    $productHistoryEvents
);
$productHistoryMapper = new ProductHistoryMapper(
    $productHistoryEvents,
    $productHistoryPresenter
);
$productHistoryService = new ProductHistoryService(
    $productRepository,
    $productHistoryRepository,
    $productHistoryMapper,
    $productHistoryEvents
);
$productImages = new ProductImageService(
    $productRepository,
    $productDocuments,
    (string) $config->get('paths.STORAGE_PATH', STORAGE_PATH),
    $audit
);
$productSimilarService = new ProductSimilarService(
    $writeConnectionProvider,
    new ProductSimilarRepository($connection, $writeConnectionProvider),
    $audit
);
$productKitService = new ProductKitService($writeConnectionProvider, $productKitRepository, $audit);
$productFamilyRepository = new ProductFamilyRepository($connection, $writeConnectionProvider);
$productAttributeRepository = new ProductAttributeRepository($connection, $writeConnectionProvider);
$productVariantRepository = new ProductVariantRepository($connection, $writeConnectionProvider);
$productFamilyService = new ProductFamilyService(
    $connection,
    $productFamilyRepository,
    $audit
);
$productAttributeService = new ProductAttributeService(
    $productAttributeRepository,
    $audit
);
$productVariantService = new ProductVariantService(
    $writeConnectionProvider,
    $productFamilyRepository,
    $productAttributeRepository,
    $productVariantRepository,
    $audit
);
$inventoryRepository = new InventoryRepository($writeConnectionProvider);
$inventoryIdempotency = new InventoryIdempotencyRepository($writeConnectionProvider);
$inventory = new InventoryService(
    $inventoryRepository,
    $folioService,
    $inventoryIdempotency,
    $auditRepository
);
$inventoryTransfers = new InventoryTransferService(
    $inventoryRepository,
    $folioService,
    $inventoryIdempotency,
    $auditRepository
);
$inventoryQueries = new InventoryQueryRepository($connection);
$mailConfiguration = new MailConfigurationService(
    new MailConfigurationRepository($connection, $writeConnectionProvider)
);
$productTicketEmailNotifications = new ProductTicketEmailNotificationService(
    $mailConfiguration,
    new ProductTicketEmailOutboxService(
        new ProductTicketEmailOutboxRepository($connection),
        new ProductTicketEmailTemplateRenderer(),
        new ProductTicketEmailTemplatePayloadBuilder(
            (string) $config->get('app.url', 'http://localhost:8000'),
            (string) $config->get('app.timezone', 'America/Mexico_City'),
            in_array(
                strtolower((string) $config->get('app.env', 'production')),
                ['local', 'development', 'test'],
                true
            )
        ),
        new ProductTicketEmailOutboxRepository($writeConnectionProvider)
    )
);
$mailConfigurationWrite = new MailConfigurationService(
    new MailConfigurationRepository($connection, $writeConnectionProvider)
);
$productTicketEmailNotificationsWrite = new ProductTicketEmailNotificationService(
    $mailConfigurationWrite,
    new ProductTicketEmailOutboxService(
        new ProductTicketEmailOutboxRepository($writeConnectionProvider),
        new ProductTicketEmailTemplateRenderer(),
        new ProductTicketEmailTemplatePayloadBuilder(
            (string) $config->get('app.url', 'http://localhost:8000'),
            (string) $config->get('app.timezone', 'America/Mexico_City'),
            in_array(
                strtolower((string) $config->get('app.env', 'production')),
                ['local', 'development', 'test'],
                true
            )
        )
    )
);
$productRequestTickets = new ProductRequestTicketService(
    new ProductRequestTicketRepository($connection),
    $productTicketEmailNotifications
);
$productRequestTicketsWrite = new ProductRequestTicketService(
    new ProductRequestTicketRepository($writeConnectionProvider),
    $productTicketEmailNotificationsWrite,
    new ResponsibleRecipientResolver(
        new ResponsibleRecipientRepository($readConnectionProvider)
    )
);
$userScope = new UserScopeService(new ScopeRepository($connection, $writeConnectionProvider));
$scopeContext = new ScopeContextService($userScope, $session);
$catalogController = new CatalogController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $catalogs
);
$classificationController = new ClassificationController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $catalogs,
    $classifications
);
$exchangeRateController = new ExchangeRateController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $catalogs,
    $exchangeRates
);
$satCatalogController = new SatCatalogController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $catalogs,
    $satCatalogs
);
$companyController = new CompanyController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $companies
);
$warehouseController = new WarehouseController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $warehouses,
    $companies
);
$folioSeriesController = new FolioSeriesController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $folioSeriesRepository
);
$profileController = new ProfileController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $profiles,
    $userPhotoStorage,
    $vcards,
    $vcardPrivacy,
    $vcardProducts
);
$credentialController = new CredentialController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $credentials,
    $credentialTokens,
    $credentialQr,
    $vcards,
    $session,
    $audit
);
$publicVcardController = new PublicVcardController(
    $config,
    $vcards,
    $vcardVcf,
    $vcardQr,
    $vcardProducts
);
$publicCredentialController = new PublicCredentialController(
    $config,
    $credentialVerification
);
$productController = new ProductController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $products,
    $productImages,
    $productSimilarService,
    $productKitService
);
$productHistoryController = new ProductHistoryController($productHistoryService);
$productHistoryPageController = new ProductHistoryPageController(
    $config,
    $auth,
    $scopeContext,
    $csrf,
    $products,
    $productHistoryService
);
$productSimilarController = new ProductSimilarController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $productSimilarService
);
$productKitController = new ProductKitController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $productKitService
);
$productFamilyController = new ProductFamilyController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $productFamilyService
);
$productAttributeController = new ProductAttributeController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $productAttributeService
);
$productVariantController = new ProductVariantController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $productFamilyService,
    $productVariantService
);
$priceListController = new PriceListController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $priceLists
);
$productPriceController = new ProductPriceController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $productPrices
);
$inventoryController = new InventoryController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $inventory,
    $inventoryQueries
);
$inventoryTransferController = new InventoryTransferController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $inventoryTransfers,
    $inventoryQueries
);
$mailConfigurationController = new MailConfigurationController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $mailConfiguration
);
$outboxAuditRepository = new AuditRepository($writeConnectionProvider);
$outboxAuditService = new AuditService($outboxAuditRepository);
$mailOutboxController = new MailOutboxController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    new MailOutboxQueryRepository($connection),
    new MailOutboxActionService(
        $writeConnectionProvider,
        new MailOutboxActionRepository($writeConnectionProvider),
        $outboxAuditService,
        $outboxAuditRepository
    )
);
$auditController = new AuditController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    new AuditQueryRepository($connection)
);
$productRequestTicketController = new ProductRequestTicketController(
    $auth,
    $productRequestTickets,
    $permissions,
    null,
    $config,
    $scopeContext,
    $csrf,
    $productRequestTicketsWrite
);
$adminUserRepository = new UserRepository($connection, $writeConnectionProvider);
$adminRoleRepository = new \App\Infrastructure\Repositories\RoleRepository($connection, $writeConnectionProvider);
$adminScopeRepository = new ScopeRepository($connection, $writeConnectionProvider);
$adminUserService = new \App\Domain\Users\UserAdminService(
    $adminUserRepository,
    $adminRoleRepository,
    $adminScopeRepository,
    $audit,
    $credentialTokenRepository
);
$adminUserController = new AdminUserController(
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $adminUserService,
    new UserReadService(
        $adminUserRepository,
        $adminRoleRepository,
        $adminScopeRepository,
        $permissions,
        new AuditQueryRepository($connection)
    ),
    $adminUserRepository,
    $adminRoleRepository,
    $adminScopeRepository
);

$router = new Router();
$router->middleware(new SecurityHeadersMiddleware());
$router->middleware(new ErrorHandlingMiddleware($errorHandler));
$router->middleware(new CsrfMiddleware($csrf));

$registerRoutes = require ROUTES_PATH . '/web.php';
$registerRoutes(
    $router,
    $config,
    $auth,
    $permissions,
    $scopeContext,
    $csrf,
    $catalogController,
    $classificationController,
    $exchangeRateController,
    $satCatalogController,
    $companyController,
    $warehouseController,
    $folioSeriesController,
    $profileController,
    $credentialController,
    $publicVcardController,
    $publicCredentialController,
    $productController,
    $productHistoryController,
    $productHistoryPageController,
    $productSimilarController,
    $productFamilyController,
    $productAttributeController,
    $productVariantController,
    $productKitController,
    $priceListController,
    $productPriceController,
    $inventoryController,
    $inventoryTransferController,
    $mailConfigurationController,
    $mailOutboxController,
    $auditController,
    $productRequestTicketController,
    $adminUserController
);

return new App($router, $config, $debug, $errorHandler);
