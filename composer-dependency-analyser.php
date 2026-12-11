<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The declared dependencies, checked against the code that uses them.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/migrations', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->addPathToScan(__DIR__.'/fixtures', isDev: true)
    // Used through the configuration, the templates, the front controller or the console, never by a class of src/.
    ->ignoreErrorsOnPackages([
        'doctrine/doctrine-migrations-bundle',
        'phil/accessibility-statement-bundle',
        'phil/browser-security-bundle',
        'phil/contact-form-bundle',
        'phil/cors-bundle',
        'phil/doctrine-behaviours-bundle',
        'phil/legal-notices-bundle',
        'phil/monitoring-bundle',
        'phil/sitemap-bundle',
        'phil/spam-protection-bundle',
        'phil/structured-data-bundle',
        'phil/ux-bundle',
        'phil/ux-css',
        'phil/ux-easyadmin-bundle',
        'phil/ux-kit',
        'phil/well-known-bundle',
        'symfony/asset',
        'symfony/asset-mapper',
        'symfony/console',
        'symfony/flex',
        'symfony/intl',
        'symfony/lock',
        'symfony/messenger',
        'symfony/monolog-bundle',
        // The brotli and zstd commands AssetMapper compresses the assets with, in prod.
        'symfony/process',
        'symfony/rate-limiter',
        'symfony/runtime',
        'symfony/security-csrf',
        'symfony/stimulus-bundle',
        'symfony/translation',
        'symfony/twig-bundle',
        'symfony/ux-turbo',
        'symfony/ux-twig-component',
        'symfony/web-link',
        'symfony/yaml',
        'twig/extra-bundle',
        'twig/intl-extra',
    ], [ErrorType::UNUSED_DEPENDENCY])
    // The .env files are read by the front controller and the console through the runtime, the tests read them directly.
    ->ignoreErrorsOnPackage('symfony/dotenv', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    // The circuits and the HTTP clients behind them are declared in the configuration; only the tests reach them, and the
    // clock is the service the circuits and the feature flags measure time on.
    ->ignoreErrorsOnPackages(['phil/circuit-breaker-bundle', 'symfony/http-client'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    ->ignoreErrorsOnPackage('symfony/clock', [ErrorType::UNUSED_DEPENDENCY])
    // The mailer is declared in the configuration and sends through phil/contact-form-bundle; only the test of the
    // sender of the site reaches it.
    ->ignoreErrorsOnPackage('symfony/mailer', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    // Required by Symfony and its components, which the analysis does not follow.
    ->ignoreErrorsOnExtensions(['ext-ctype', 'ext-iconv', 'ext-simplexml', 'ext-xml'], [ErrorType::UNUSED_DEPENDENCY]);
