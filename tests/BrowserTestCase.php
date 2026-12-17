<?php

namespace Tests;

use App\Models\Sale;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Http;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Api\PendingAwaitablePage;
use Tests\Support\BuildsBusiness;
use Tests\Support\NormalizeBrowserRequest;

/**
 * Base de los tests de navegador: la empresa de BuildsBusiness, con sesiones de
 * verdad. Ningún test sale a internet.
 */
abstract class BrowserTestCase extends TestCase
{
    use BuildsBusiness;

    protected function setUp(): void
    {
        parent::setUp();

        // Sesiones de verdad: la de los demás tests no guarda la cookie.
        config([
            'session.driver' => 'file', 'session.files' => sys_get_temp_dir(),
            'session.domain' => null, 'session.secure' => false,
        ]);
        // Los casos comparan los mensajes en español, sin depender del APP_LOCALE del .env.
        $this->app->setLocale('es');
        Http::preventStrayRequests();
        $this->app->make(Kernel::class)->prependMiddleware(NormalizeBrowserRequest::class);

        $this->seedBusiness();
    }

    /** Elige una opción de un desplegable, ubicado por el texto que muestra. */
    public function pick(AwaitableWebpage|PendingAwaitablePage $page, string $shown, string $option): AwaitableWebpage
    {
        return $page
            ->click("[role=\"combobox\"]:has-text(\"{$shown}\") >> nth=0")
            ->click("[role=\"option\"]:has-text(\"{$option}\")");
    }
}
