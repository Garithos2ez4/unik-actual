<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Envios\EnvioProvinciaController;
use App\Http\Controllers\Envios\EnvioProvinciaExportController;
use App\Http\Controllers\Envios\EnvioProvinciaTrackingController;
use App\Http\Controllers\Envios\EnvioProvinciaDictionaryController;
use App\Http\Controllers\Api\MarvisurSyncController;
use App\Http\Controllers\Api\EmtrafesaSyncController;
use App\Http\Controllers\Api\OlvaSyncController;
use App\Http\Controllers\Api\ShalomSyncController;
use App\Http\Controllers\Api\ShalomTarifaController;
use App\Http\Controllers\DeltronController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Productos\ProductoController;
use App\Http\Controllers\Productos\ProductoPackController;
use App\Http\Controllers\Productos\ProductoFalabellaController;
use App\Http\Controllers\Productos\ProductoMercadoLibreController;
use App\Http\Controllers\Productos\ProductoPrecioController;
use App\Http\Controllers\Productos\ProductoHerramientaController;
use App\Http\Controllers\LiquidacionController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\IngresoController;
use App\Http\Controllers\Egreso\EgresoController;
use App\Http\Controllers\Egreso\EgresoMasivoController;
use App\Http\Controllers\Plataformas\PlataformaBaseController;
use App\Http\Controllers\Plataformas\FalabellaController;
use App\Http\Controllers\Plataformas\RipleyController;
use App\Http\Controllers\PublicidadController;
use App\Http\Controllers\VentaController;
use App\Http\Controllers\PublicacionController;
use App\Http\Controllers\CalculadoraController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\Plataformas\MercadoLibreController;
use App\Http\Controllers\DeliveryFlexController;
use App\Http\Controllers\Configuracion\ConfigWebController;
use App\Http\Controllers\Configuracion\ConfigCalculosController;
use App\Http\Controllers\Configuracion\ConfigProductosController;
use App\Http\Controllers\Configuracion\ConfigInventarioController;
use App\Http\Controllers\Configuracion\ConfigEspecificacionesController;
use App\Http\Controllers\Configuracion\ConfigAlertasController;
use App\Http\Controllers\DocumentoController;
use App\Http\Controllers\GarantiaController;
use App\Http\Controllers\PdfController;
use App\Http\Controllers\LicenciaController;
use App\Http\Controllers\ReclamoPlataformaController;
use App\Http\Controllers\Analytics\AnalyticsController;
use App\Http\Controllers\Analytics\AnalyticsFallabellaController;
use App\Http\Controllers\Analytics\AnalyticsMercadolibreController;
use App\Http\Controllers\Analytics\AnalyticsRipleyController;
use App\Http\Controllers\Analytics\AnalyticsEnviosController;
use App\Http\Controllers\GananciaController;
use App\Http\Controllers\ReviewController;

//scripts
use App\Http\Controllers\ScriptController;
use App\Http\Controllers\TrasladoController;
use App\Http\Controllers\FormularioPublicoController;
use App\Http\Controllers\CatalogoPreciosPublicoController;

Route::withoutMiddleware(['validate.session'])->group(function () {
    Route::get('/', [LoginController::class, 'index'])->name('login');
    Route::post('/', [LoginController::class, 'validation'])->middleware('throttle:login')->name('validation');

    // Formulario público para clientes (sin sesión)
    Route::prefix('formulario-envio')->group(function () {
        Route::get('/api/provincias/{idDepartamento}', [FormularioPublicoController::class, 'provincias']);
        Route::get('/api/destinos/{idProvincia}', [FormularioPublicoController::class, 'destinos']);
        Route::get('/api/subagencias/{idAgencia}/{idDestino}', [FormularioPublicoController::class, 'subagencias']);
        Route::post('/api/buscar-cliente', [FormularioPublicoController::class, 'buscarCliente'])->middleware('throttle:busqueda');
        Route::get('/api/buscar-cliente/{token}/{documento}', [FormularioPublicoController::class, 'buscarCliente'])->middleware('throttle:busqueda');
        Route::get('/{token}', [FormularioPublicoController::class, 'show'])->name('formulario.publico.show');
        Route::post('/{token}', [FormularioPublicoController::class, 'store'])->name('formulario.publico.store');
    });

    // Catálogo público de precios (PDF seguro con token cifrado)
    Route::prefix('catalogo-precios')->group(function () {
        Route::post('/generar-token', [CatalogoPreciosPublicoController::class, 'generarToken'])->name('catalogo.precios.token');
        Route::get('/pdf/ver/{token}', [CatalogoPreciosPublicoController::class, 'verPdf'])->middleware('throttle:30,1')->name('catalogo.precios.pdf.ver');
        Route::get('/pdf/descargar/{token}', [CatalogoPreciosPublicoController::class, 'descargarPdf'])->middleware('throttle:30,1')->name('catalogo.precios.pdf.descargar');
        Route::get('/descargar/{token}', [CatalogoPreciosPublicoController::class, 'descargarPdf'])->middleware('throttle:30,1');
    });
});



Route::middleware(['validate.session'])->group(function () {

    // Agrega esta línea con las demás rutas
    Route::get('/descargar-licencia/{id}', [LicenciaController::class, 'descargarLicencia'])->name('licencia.descargar');
    Route::get('/dashboard', [HomeController::class, 'index'])->name('dashboard');
    Route::post('/dashboard/alertas/{id}/ignorar', [HomeController::class, 'ignorarAlerta'])->name('alertas.ignorar');
    Route::get('/top-compradores', [HomeController::class, 'topCompradores'])->name('top-compradores');

    // Rutas de analítica y herramientas
    Route::get('/dashboard/analitica', [AnalyticsController::class, 'index'])->name('dashboard.analitica');
    Route::get('/dashboard/analitica/falabella', [AnalyticsFallabellaController::class, 'falabella'])->name('dashboard.analitica.falabella');

    // Egresos Pendientes
    Route::get('/dashboard/herramientas/egresos-pendientes', [\App\Http\Controllers\Egreso\EgresoPendienteController::class, 'index'])->name('egresos.pendientes');

    // Delivery Flex
    Route::get('/dashboard/logistica/delivery-flex', [DeliveryFlexController::class, 'index'])->name('delivery.flex');
    Route::post('/dashboard/logistica/delivery-flex/reorder', [DeliveryFlexController::class, 'reorder'])->name('delivery.flex.reorder');
    Route::match(['get', 'post'], '/dashboard/logistica/delivery-flex/manual-complete/{id}', [DeliveryFlexController::class, 'completeManual'])->name('delivery.flex.completeManual');
    Route::match(['get', 'post', 'put'], '/dashboard/logistica/delivery-flex/manual/{id}/complete', [DeliveryFlexController::class, 'completeManual'])->name('delivery.flex.completeManualAlt');
    Route::post('/dashboard/logistica/delivery-flex/manual', [DeliveryFlexController::class, 'storeManual'])->name('delivery.flex.store');
    Route::put('/dashboard/logistica/delivery-flex/manual/{id}', [DeliveryFlexController::class, 'updateManual'])->name('delivery.flex.update');
    Route::delete('/dashboard/logistica/delivery-flex/manual/{id}', [DeliveryFlexController::class, 'destroyManual'])->name('delivery.flex.destroy');
    Route::get('/dashboard/logistica/delivery-flex/buscar-productos', [DeliveryFlexController::class, 'searchProductos'])->middleware('throttle:busqueda')->name('delivery.flex.searchProductos');
    Route::get('/dashboard/logistica/delivery-flex/buscar-clientes', [DeliveryFlexController::class, 'searchClientes'])->name('delivery.flex.searchClientes');
    Route::get('/dashboard/logistica/delivery-flex/manual/{id}', [DeliveryFlexController::class, 'getManual'])->name('delivery.flex.getManual');
    Route::post('/dashboard/logistica/delivery-flex/update-delivery-info/{orderId}', [DeliveryFlexController::class, 'updateDeliveryInfo'])->name('delivery.flex.updateDeliveryInfo');
    Route::post('/dashboard/logistica/delivery-flex/update-pin/{orderId}', [DeliveryFlexController::class, 'updatePin'])->name('delivery.flex.updatePin');
    Route::get('/dashboard/logistica/delivery-flex/pdf/{zona}', [DeliveryFlexController::class, 'downloadPdf'])->name('delivery.flex.pdf');

    Route::get('/dashboard/herramientas/scraper-falabella', [AnalyticsFallabellaController::class, 'scraperFalabella'])->name('dashboard.herramientas.scraper_falabella');
    Route::get('/dashboard/herramientas/scraper-mercadolibre', [AnalyticsMercadolibreController::class, 'scraperMercadolibre'])->name('dashboard.herramientas.scraper_mercadolibre');
    Route::get('/dashboard/herramientas/scraper-mercadolibre-v2', [AnalyticsMercadolibreController::class, 'scraperMercadolibreV2'])->name('dashboard.herramientas.scraper_mercadolibre_v2');
    Route::get('/dashboard/herramientas/scraper-ripley', [AnalyticsRipleyController::class, 'scraperRipley'])->name('dashboard.herramientas.scraper_ripley');
    Route::get('/dashboard/analitica/mercadolibre', [AnalyticsMercadolibreController::class, 'index'])->name('dashboard.analitica.mercadolibre');
    Route::get('/dashboard/analitica/ripley', [AnalyticsRipleyController::class, 'index'])->name('dashboard.analitica.ripley');
    Route::get('/dashboard/analitica/tienda', [AnalyticsController::class, 'tienda'])->name('dashboard.analitica.tienda');
    Route::get('/dashboard/analitica/tienda/data', [AnalyticsController::class, 'tiendaData'])->name('dashboard.analitica.tienda.data');
    Route::get('/dashboard/analitica/producto', [AnalyticsController::class, 'productoHistorialIndex'])->name('dashboard.analitica.producto');
    Route::get('/dashboard/analitica/producto/data', [AnalyticsController::class, 'productoHistorialData'])->name('dashboard.analitica.producto.data');

    // Rutas de Analítica de Envíos
    Route::get('/dashboard/analitica/envios', [AnalyticsEnviosController::class, 'index'])->name('dashboard.analitica.envios');
    Route::get('/dashboard/analitica/envios/top-provincias', [AnalyticsEnviosController::class, 'getTopProvincias'])->name('dashboard.analitica.envios.provincias');
    Route::get('/dashboard/analitica/envios/top-clientes', [AnalyticsEnviosController::class, 'getTopClientes'])->name('dashboard.analitica.envios.clientes');
    Route::get('/dashboard/analitica/envios/top-agencias', [AnalyticsEnviosController::class, 'getTopAgencias'])->name('dashboard.analitica.envios.agencias');
    Route::get('/dashboard/analitica/envios/top-usuarios', [AnalyticsEnviosController::class, 'getTopUsuarios'])->name('dashboard.analitica.envios.usuarios');

    // Ganancias
    Route::get('/ganancias/all', [GananciaController::class, 'getAllGanancias'])->name('ganancias.all');
    Route::get('/ganancias/ripley', [GananciaController::class, 'getRipleyGanancias'])->name('ganancias.ripley');
    Route::get('/ganancias/detalles', [GananciaController::class, 'getAllGananciasPorDetalle'])->name('ganancias.detalles');
    Route::get('/ganancias/venta/{idVenta}', [GananciaController::class, 'getGananciaPorVenta'])->name('ganancias.venta');

    Route::get('/home', fn() => redirect()->route('dashboard'))->name('home');
    Route::get('/dashboard/stockmin', [HomeController::class, 'stockMinDashboard'])->name('stockmindashboard');
    Route::get('/dashboard/inventario/{estado}', [HomeController::class, 'dashboardInventario'])->name('dashboardinventario');

    Route::get('/calculadora', [CalculadoraController::class, 'index'])->name('calculadora');
    Route::get('/calculadora/cotizador', [CalculadoraController::class, 'cotizador'])->middleware('throttle:cotizador')->name('calculadora.cotizador');
    Route::get('/calculadora/calculate', [CalculadoraController::class, 'calculate'])->middleware('throttle:cotizador')->name('calculadora-calculate');

    Route::get('/ingresos/searchingresos', [IngresoController::class, 'searchIngreso'])->name('searchingresos');
    Route::get('/ingresos/getoneingreso', [IngresoController::class, 'getOneIngreso'])->name('getoneingreso');

    // Rutas para División de Packs (Deben ir antes de /{month} para evitar colisión)
    Route::get('/ingresos/verificar-pack', [IngresoController::class, 'verificarPack'])->name('verificarpack');
    Route::post('/ingresos/dividir-pack', [IngresoController::class, 'dividirPack'])->name('dividirpack');
    Route::post('/ingresos/reunir-pack', [IngresoController::class, 'reunirPack'])->name('reunirpack');
    Route::get('/ingresos/componentes-reunion', [IngresoController::class, 'getComponentesReunion'])->name('componentesreunion');
    Route::get('/ingresos/buscar-pack-por-serie', [IngresoController::class, 'buscarPackPorSerie'])->name('buscarpackporserie');
    Route::get('/ingresos/buscar-series-pack-ajax', [IngresoController::class, 'buscarSeriesPackAjax'])->name('buscarseriespackajax');

    // Rutas para Unión Libre de componentes en Pack
    Route::get('/ingresos/packs-para-union',         [IngresoController::class, 'getPacksParaUnion'])->name('packs.para.union');
    Route::get('/ingresos/buscar-padres-pack-ajax',   [IngresoController::class, 'buscarPadresPackAjax'])->name('buscar.padres.pack.ajax');
    Route::get('/ingresos/componentes-union',         [IngresoController::class, 'getComponentesUnion'])->name('componentes.union');
    Route::post('/ingresos/unir-componentes-en-pack', [IngresoController::class, 'unirComponentesEnPack'])->name('unir.componentes.pack');


    Route::get('/ingresos/{month}', [IngresoController::class, 'index'])->name('ingresos');
    Route::post('/ingreso/deleteingreso', [IngresoController::class, 'deleteIngreso'])->name('deleteingreso');
    Route::post('/ingreso/updateregistro', [IngresoController::class, 'updateRegistro'])->name('updateregistro');
    Route::post('/ingreso/insertcomprobante', [IngresoController::class, 'insertComprobante'])->name('insertcomprobante');
    Route::match(['get', 'post'], '/ingreso/insertingreso/{comprobante}', [IngresoController::class, 'insertIngreso'])->name('insertingreso');

    Route::get('/usuarios', [UsuarioController::class, 'index'])->name('usuarios');
    Route::get('/usuario/nuevo', [UsuarioController::class, 'create'])->name('nuevousuario');
    Route::post('/usuario/createuser', [UsuarioController::class, 'createUser'])->name('createuser');
    Route::post('/usuario/updatepass', [UsuarioController::class, 'updatePass'])->name('updatepass');
    Route::post('/usuario/updatebandeja', [UsuarioController::class, 'updateBandeja'])->name('updatebandeja');
    Route::post('/usuario/updateuser', [UsuarioController::class, 'updateUser'])->name('updateuser');
    Route::get('/colaboradores', [UsuarioController::class, 'colaboradoresIndex'])->name('colaboradores');
    Route::get('/usuario/getbandeja', [UsuarioController::class, 'getBandejaColaborador'])->name('getbandeja');
    Route::post('/usuario/tour-completado', [UsuarioController::class, 'marcarTourCompletado'])->name('tour.completado');

    Route::get('/productos/buscarproducto', [ProductoController::class, 'searchProduct'])->middleware('throttle:busqueda')->name('buscarproducto');

    // Liquidación
    Route::get('/productos/liquidacion', [LiquidacionController::class, 'index'])->name('productos.liquidacion');
    Route::get('/productos/liquidacion/buscar-ajax', [LiquidacionController::class, 'buscarProductoAjax'])->middleware('throttle:busqueda')->name('productos.liquidacion.buscar-ajax');
    Route::post('/productos/liquidacion/agregar', [LiquidacionController::class, 'agregarLiquidacion'])->name('productos.liquidacion.agregar');
    Route::post('/productos/liquidacion/quitar', [LiquidacionController::class, 'quitarLiquidacion'])->name('productos.liquidacion.quitar');
    Route::post('/productos/toggle-status', [ProductoController::class, 'toggleStatus'])->name('producto.toggleStatus');
    Route::get('/productos/get-utilidad/{id}', [ProductoPrecioController::class, 'getUtilidad'])->name('producto.getUtilidad');
    Route::post('/productos/update-utilidad', [ProductoPrecioController::class, 'updateUtilidad'])->name('producto.updateUtilidad');
    Route::get('/productos/searchmodelproduct', [ProductoController::class, 'searchModelProduct'])->middleware('throttle:busqueda')->name('searchmodelproduct');
    Route::get('/producto/calculate', [ProductoPrecioController::class, 'calculate'])->name('calculateproducto');
    Route::get('/productos/historial-precio-tienda/{id}', [ProductoPrecioController::class, 'obtenerHistorialPrecioTienda']);
    Route::get('/productos/{cat}/{grup}', [ProductoController::class, 'index'])->name('productos');
    Route::get('/producto/nuevoproducto', [ProductoController::class, 'create'])->name('createproducto');
    Route::get('/producto/especificaciones/{idProducto}', [ProductoController::class, 'details'])->name('details');
    Route::get('/producto/{id}/ubicacion-html', [ProductoController::class, 'obtenerUbicacionHtml']);
    Route::get('/producto/{id}/historial-precios-html', [ProductoPrecioController::class, 'obtenerHistorialPreciosHtml']);
    Route::get('/producto/{idproducto}', [ProductoController::class, 'update'])->name('producto');
    Route::post('/producto/createdetails', [ProductoController::class, 'createDetails'])->name('createdetails');
    Route::post('/producto/{idProducto}/completar-fotos', [DeltronController::class, 'completarFotosProducto'])->name('producto.completar_fotos');
    Route::post('/producto/{idProducto}/autollenar-specs', [DeltronController::class, 'autollenarSpecsProducto'])->name('producto.autollenar_specs');
    Route::post('/producto/{idProducto}/reemplazar-deltron', [DeltronController::class, 'reemplazarProductoConDeltron'])->name('producto.reemplazar_deltron');
    Route::post('/producto/updateproduct/{id}', [ProductoController::class, 'updateProduct'])->name('updateproduct');
    Route::post('/producto/insertorupdatedetails', [ProductoController::class, 'insertOrUpdateDetails'])->name('insertorupdatedetails');
    Route::post('/producto/deletedetail/{idProducto}', [ProductoController::class, 'deleteDetail'])->name('deletedetail');

    // Rutas para configuración de packs
    Route::get('/producto/{idproducto}/pack-components', [ProductoPackController::class, 'getPackComponents'])->name('producto.pack.components');
    Route::post('/producto/{idproducto}/pack-components', [ProductoPackController::class, 'addPackComponent'])->name('producto.pack.add');
    Route::put('/producto/{idproducto}/pack-components/{idHijo}', [ProductoPackController::class, 'updatePackComponent'])->name('producto.pack.update');
    Route::delete('/producto/{idproducto}/pack-components/{idHijo}', [ProductoPackController::class, 'removePackComponent'])->name('producto.pack.remove');

    // Rutas para Herramientas de Servicio (Reseteadores)
    Route::get('/producto/{idproducto}/series-herramienta', [ProductoHerramientaController::class, 'getSeriesHerramienta'])->name('producto.series.herramienta');
    Route::post('/producto/toggle-herramienta', [ProductoHerramientaController::class, 'toggleHerramienta'])->name('producto.toggle.herramienta');

    Route::post('/producto/creargrupo-rapido', [ProductoController::class, 'quickCreateGrupo'])->name('quickcreategrupo');

    // Rutas para Gestion de Variantes (Padre-Hijo)
    Route::post('/producto/crear-padre', [ProductoController::class, 'crearProductoPadre'])->name('producto.crear_padre');
    Route::post('/producto/{id}/convertir-en-padre', [ProductoController::class, 'convertirEnPadre'])->name('producto.convertir_en_padre');
    Route::post('/producto/{id}/vincular-variante', [ProductoController::class, 'vincularVariante'])->name('producto.vincular_variante');
    Route::post('/producto/{id}/crear-variante-configuracion', [ProductoController::class, 'crearVarianteConfiguracion'])->name('producto.crear_variante_configuracion');
    Route::post('/producto/{id}/desvincular-variante', [ProductoController::class, 'desvincularVariante'])->name('producto.desvincular_variante');

    // Template Falabella pre-llenado
    Route::get('/producto/{idProducto}/falabella-template', [ProductoFalabellaController::class, 'descargarTemplateFalabella'])->name('producto.falabella.template');
    Route::get('/producto/{idProducto}/falabella-template-express', [ProductoFalabellaController::class, 'descargarTemplateFalabellaExpress'])->name('producto.falabella.template.express');
    // Sugerencias de títulos (AJAX) y descarga con títulos personalizados (POST)
    Route::get('/producto/{idProducto}/falabella-titulos-sugeridos', [ProductoFalabellaController::class, 'sugerirTitulosFalabella'])->name('producto.falabella.titulos');
    Route::post('/producto/{idProducto}/falabella-template-express', [ProductoFalabellaController::class, 'descargarTemplateFalabellaExpressPost'])->name('producto.falabella.template.express.post');

    // Template MercadoLibre pre-llenado
    Route::get('/producto/{idProducto}/mercadolibre-template', [ProductoMercadoLibreController::class, 'descargarTemplateMercadoLibre'])->name('producto.mercadolibre.template');


    Route::get('/traslado', [TrasladoController::class, 'index'])->name('traslados');
    Route::post('/traslado/updateregistroalmacen', [TrasladoController::class, 'updateRegistroAlmacen'])->name('updateregistroalmacen');
    Route::get('/traslado/search-producto-ajax', [TrasladoController::class, 'searchProductoAjax'])->name('traslado.searchproducto');
    Route::get('/traslado/series-disponibles', [TrasladoController::class, 'getSeriesDisponibles'])->name('traslado.seriesdisponibles');
    Route::post('/traslado/search-multiple-series', [TrasladoController::class, 'searchMultipleSeries'])->name('traslado.searchmultipleseries');

    Route::get('/documento/searchdocument', [DocumentoController::class, 'searchDocument'])->name('searchdocument');
    Route::get('/documento/{id}/{bool?}', [DocumentoController::class, 'index'])->name('documento');
    Route::get('/documentos/{date}', [DocumentoController::class, 'list'])->name('documentos');
    Route::post('/documento/deletecomprobante', [DocumentoController::class, 'deleteComprobante'])->name('deletecomprobante');
    Route::post('/documento/editcomprobante', [DocumentoController::class, 'editComprobante'])->name('editcomprobante');
    Route::post('/documento/validateseries', [DocumentoController::class, 'validateSeries'])->name('validate.series');

    Route::get('/egresos/searchregistro', [EgresoController::class, 'searchRegistro'])->name('searchregistro');
    Route::post('/egresos/appendegreso', [EgresoController::class, 'appendEgreso'])->name('appendegreso');
    Route::post('/egresos/upgrade', [EgresoController::class, 'upgradeEgreso'])->name('upgradeegreso');
    Route::get('/egresos/pendientes-envios', [EnvioProvinciaTrackingController::class, 'pendientesEnvios'])->name('egresos.pendientes_envios');
    Route::post('/egresos/pendientes-envios/mark', [EnvioProvinciaTrackingController::class, 'markPendienteEgresado'])->name('egresos.pendientes_envios.mark');
    Route::get('/egresos/searchegreso', [EgresoController::class, 'searchEgreso'])->name('searchegreso');
    Route::get('/egresos/getoneegreso', [EgresoController::class, 'getOneRegistro'])->name('getoneegreso');
    Route::get('/egresos/nuevosegresos', [EgresoController::class, 'create'])->name('createegreso');
    Route::get('/egresos/total', [EgresoController::class, 'getTotalEgresos'])->name('egresos.total');
    Route::post('/egresos/importar', [EgresoMasivoController::class, 'importarExcel'])->name('egresos.importar');
    Route::get('/egresos/descargar-formato', [EgresoMasivoController::class, 'descargarFormato'])->name('egresos.formato');
    Route::get('/egresos/masivos', [EgresoMasivoController::class, 'egresosMasivos'])->name('egresos.masivos');
    Route::get('/egresos/search-producto-ajax', [EgresoController::class, 'searchProductoAjax'])->name('egresos.searchproducto');
    Route::get('/egresos/series-disponibles', [EgresoController::class, 'getSeriesDisponibles'])->name('egresos.seriesdisponibles');
    Route::get('/egresos/costo-registro', [EgresoController::class, 'getCostoRegistro'])->name('egresos.costoregistro');
    Route::post('/egresos/calcular-costo-ensamble', [EgresoController::class, 'calcularCostoEnsamble'])->name('egresos.calcularcostoensamble');
    Route::get('/egresos/check-stock', [EgresoController::class, 'checkStock'])->name('egresos.checkstock');
    Route::get('/egresos/{month}', [EgresoController::class, 'index'])->name('egresos');
    Route::post('/egresos/insertegreso', [EgresoController::class, 'insertEgreso'])->name('insertegreso');
    Route::post('/egresos/devolucionegreso', [EgresoController::class, 'devolucionEgreso'])->name('devolucionegreso');
    Route::post('/egresos/anular', [EgresoController::class, 'anularEgreso'])->name('anularegreso');

    // Deltron Compras
    Route::get('/compras/deltron-ofertas', [DeltronController::class, 'indexStock'])->name('compras.deltron');
    Route::post('/compras/deltron-ofertas/sync', [DeltronController::class, 'syncManual'])->name('compras.deltron.sync');
    Route::get('/compras/deltron/consultar-tiempo-real', [DeltronController::class, 'consultarTiempoReal'])->middleware('throttle:busqueda')->name('compras.deltron.consultar');
    Route::get('/compras/deltron/precio-tiempo-real', [DeltronController::class, 'consultarPrecioTiempoReal'])->middleware('throttle:busqueda')->name('compras.deltron.precio');
    Route::get('/compras/deltron/promocion-detalle/{promo_id?}', [DeltronController::class, 'consultarPromocionDetalle'])->middleware('throttle:busqueda')->where('promo_id', '.*')->name('compras.deltron.promocion.detalle');
    Route::get('/compras/deltron/ficha-sku/{sku?}', [DeltronController::class, 'consultarFichaSku'])->middleware('throttle:busqueda')->where('sku', '.*')->name('compras.deltron.ficha.sku');
    Route::get('/compras/deltron/ofertas-candidatas', [DeltronController::class, 'getOfertasCandidatas'])->middleware('throttle:busqueda')->name('compras.deltron.ofertas.candidatas');
    Route::get('/compras/deltron/catalogo-candidatos', [DeltronController::class, 'getCatalogoCandidatos'])->middleware('throttle:busqueda')->name('compras.deltron.catalogo.candidatos');
    Route::post('/compras/deltron/importar-lote-ofertas', [DeltronController::class, 'importarLoteOfertas'])->name('compras.deltron.importar.lote');

    // Seguimiento de Laptops ML US (Reemplazo de Libro11.xlsx)
    Route::prefix('dashboard/laptops/seguimiento')->name('laptops.seguimiento.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Productos\LaptopSeguimientoController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Productos\LaptopSeguimientoController::class, 'store'])->name('store');
        Route::post('/{id}/inline', [\App\Http\Controllers\Productos\LaptopSeguimientoController::class, 'updateInline'])->name('inline');
        Route::delete('/{id}', [\App\Http\Controllers\Productos\LaptopSeguimientoController::class, 'destroy'])->name('destroy');
        Route::post('/importar-excel', [\App\Http\Controllers\Productos\LaptopSeguimientoController::class, 'importarExcel'])->name('importar');
        Route::post('/importar-alcosto', [\App\Http\Controllers\Productos\LaptopSeguimientoController::class, 'importarAlcosto'])->name('importar-alcosto');
        Route::post('/importar-asia', [\App\Http\Controllers\Productos\LaptopSeguimientoController::class, 'importarAsia'])->name('importar-asia');
        Route::post('/importar-cuad', [\App\Http\Controllers\Productos\LaptopSeguimientoController::class, 'importarCuad'])->name('importar-cuad');
        Route::post('/importar-dm', [\App\Http\Controllers\Productos\LaptopSeguimientoController::class, 'importarDm'])->name('importar-dm');
        Route::post('/vincular-automatico', [\App\Http\Controllers\Productos\LaptopSeguimientoController::class, 'vincularAutomatico'])->name('vincular');
        Route::post('/sync-frecuencias', [\App\Http\Controllers\Productos\LaptopSeguimientoController::class, 'syncFrecuencias'])->name('sync-frecuencias');
        Route::get('/exportar-excel', [\App\Http\Controllers\Productos\LaptopSeguimientoController::class, 'exportarExcel'])->name('exportar');
    });

    // Rutas para Ventas
    Route::prefix('ventas')->name('ventas.')->group(function () {
        Route::get('/', [VentaController::class, 'index'])->name('index');
        Route::get('/laptops-aio', [VentaController::class, 'getVentasLaptopsAio'])->name('laptops_aio');
        Route::get('/{id}', [VentaController::class, 'show'])->name('show');
        Route::post('/store', [VentaController::class, 'store'])->name('store');
    });

    Route::get('/garantia/creategarantia', [GarantiaController::class, 'create'])->name('creategarantia');
    Route::get('/garantias/{date}', [GarantiaController::class, 'index'])->name('garantias');
    Route::post('/garantia/insertgarantia', [GarantiaController::class, 'insertGarantia'])->name('insertgarantia');
    Route::get('/garantia/searchregistro', [GarantiaController::class, 'searchRegistro'])->name('garantia.searchregistro');
    Route::get('/garantia/getoneegreso', [GarantiaController::class, 'getOneRegistro'])->name('garantia.getoneegreso');

    Route::get('/plataformas', [PlataformaBaseController::class, 'index'])->name('plataformas');
    Route::post('/plataforma/updatecuenta', [PlataformaBaseController::class, 'updateCuentas'])->name('updatecuenta');
    Route::post('/plataforma/createcuenta', [PlataformaBaseController::class, 'createCuenta'])->name('createcuenta');
    Route::get('/plataformas/faltantes', [PlataformaBaseController::class, 'faltantes'])->name('plataformas.faltantes');

    // Envios a Provincias
    Route::prefix('envios-provincias')->name('envios.')->group(function () {
        Route::get('/', [EnvioProvinciaController::class, 'index'])->name('index');
        Route::get('/create', [EnvioProvinciaController::class, 'create'])->name('create');
        Route::post('/store', [EnvioProvinciaController::class, 'store'])->name('store');
        Route::get('/edit/{id}', [EnvioProvinciaController::class, 'edit'])->name('edit');
        Route::put('/update/{id}', [EnvioProvinciaController::class, 'update'])->name('update');
        Route::post('/toggle-despachado', [EnvioProvinciaController::class, 'toggleDespachado'])->name('toggle-despachado');
        Route::get('/pdf', [EnvioProvinciaExportController::class, 'pdf'])->name('pdf');
        Route::get('/excel', [EnvioProvinciaExportController::class, 'excel'])->name('excel');
        Route::get('/etiquetas', [EnvioProvinciaExportController::class, 'etiquetas'])->name('etiquetas');
        Route::get('/lista-productos', [EnvioProvinciaExportController::class, 'listaProductos'])->name('listaProductos');
        Route::get('/solicitudes', [EnvioProvinciaTrackingController::class, 'obtenerSolicitudes'])->name('solicitudes');
        Route::get('/sync-marvisur', [MarvisurSyncController::class, 'sync']);
        Route::get('/sync-emtrafesa', [EmtrafesaSyncController::class, 'sync']);
        Route::get('/sync-olva', [OlvaSyncController::class, 'sync']);
        Route::get('/sync-shalom', [ShalomSyncController::class, 'sync']);
        Route::get('/sync-all', [EnvioProvinciaDictionaryController::class, 'syncAllAgencias']);
        Route::get('/shalom-terminals', [ShalomTarifaController::class, 'getTerminals']);
        Route::post('/shalom-cotizar', [ShalomTarifaController::class, 'calculate']);
        Route::get('/shalom-restricciones', [ShalomTarifaController::class, 'getRestricciones']);
        Route::get('/olva-cajas', [\App\Http\Controllers\Api\OlvaTarifaController::class, 'getCajas']);

        // AJAX Endpoints
        Route::get('/buscar-registro', [\App\Http\Controllers\Envios\EnvioProvinciaApiController::class, 'buscarRegistro'])->name('buscar-registro');
        Route::get('/ultimo-envio-cliente/{idCliente}', [\App\Http\Controllers\Envios\EnvioProvinciaApiController::class, 'getUltimoEnvioCliente'])->name('ultimo-envio-cliente');
        Route::get('/provincias-por-departamento/{idDepartamento}', [\App\Http\Controllers\Envios\EnvioProvinciaApiController::class, 'getProvinciasPorDepartamento'])->name('provincias-por-departamento');
        Route::get('/destinos-por-provincia/{idProvincia}', [\App\Http\Controllers\Envios\EnvioProvinciaApiController::class, 'getDestinosPorProvincia'])->name('destinos-por-provincia');
        Route::get('/subagencias-por-agencia-y-destino/{idAgencia}/{idDestino}', [\App\Http\Controllers\Envios\EnvioProvinciaApiController::class, 'getSubAgenciasPorAgenciaYDestino'])->name('subagencias-por-agencia-y-destino');
        Route::post('/agencia', [\App\Http\Controllers\Envios\EnvioProvinciaDictionaryController::class, 'storeAgencia'])->name('agencia.store');
        Route::post('/sub-agencia', [\App\Http\Controllers\Envios\EnvioProvinciaDictionaryController::class, 'storeSubAgencia'])->name('subagencia.store');
        Route::post('/provincia', [\App\Http\Controllers\Envios\EnvioProvinciaDictionaryController::class, 'storeProvincia'])->name('provincia.store');
        Route::post('/destino', [\App\Http\Controllers\Envios\EnvioProvinciaDictionaryController::class, 'storeDestino'])->name('destino.store');
        Route::post('/generar-link', [\App\Http\Controllers\Envios\EnvioProvinciaTrackingController::class, 'generarLinkPublico'])->name('generar-link');
        Route::post('/regenerar-link/{id}', [\App\Http\Controllers\Envios\EnvioProvinciaTrackingController::class, 'regenerarLink'])->name('regenerar-link');
        Route::get('/tracking-flores/{id}', [\App\Http\Controllers\Envios\EnvioProvinciaTrackingController::class, 'trackFlores'])->name('tracking-flores');
    });
    // REVIEWS
    Route::get('/dashboard/reviews', [ReviewController::class, 'index'])->name('reviews.index');
    Route::post('/dashboard/reviews/{id}/estado', [ReviewController::class, 'updateEstado'])->name('reviews.estado');

    // FALABELLA
    Route::prefix('plataformas/falabella')->name('plataformas.falabella.')->group(function () {
        Route::get('/productos', [FalabellaController::class, 'productos'])->name('productos');
        Route::get('/catalogo-fbf', [FalabellaController::class, 'publicaciones'])->name('publicaciones');
        Route::get('/seller', [FalabellaController::class, 'sellerFalabella'])->name('seller');
        Route::get('/orders', [FalabellaController::class, 'orders'])->name('orders');
        Route::get('/order/{order_id}', [FalabellaController::class, 'orderDetails'])->name('order-details');
        Route::post('/sync-orders', [FalabellaController::class, 'syncOrders'])->name('sync-orders');
        Route::get('/picking', [FalabellaController::class, 'picking'])->name('picking');
        Route::get('/picking-pdf', [FalabellaController::class, 'pickingPdf'])->name('picking.pdf');
        Route::get('/etiquetas', [FalabellaController::class, 'etiquetas'])->name('etiquetas');
        Route::get('/etiquetas-pdf', [FalabellaController::class, 'etiquetasPdf'])->name('etiquetas.pdf');
        Route::get('/etiquetas-oficiales-pdf', [FalabellaController::class, 'etiquetasOficialesPdf'])->name('etiquetas-oficiales.pdf');
        Route::get('/devoluciones', [FalabellaController::class, 'returns'])->name('devoluciones');
        Route::post('/sync-devoluciones', [FalabellaController::class, 'syncReturns'])->name('sync-devoluciones');
    });

    // RIPLEY
    Route::prefix('plataformas/ripley')->name('plataformas.ripley.')->group(function () {
        Route::get('/orders', [RipleyController::class, 'orders'])->name('orders');
        Route::get('/catalogo', [RipleyController::class, 'publicaciones'])->name('catalogo');
        Route::get('/etiquetas', [RipleyController::class, 'etiquetas'])->name('etiquetas');
        Route::get('/etiquetas/descargar', [RipleyController::class, 'etiquetasDescargar'])->name('etiquetas.descargar');
    });

    // MERCADO LIBRE
    Route::prefix('plataformas/mercadolibre')->name('plataformas.ml.')->group(function () {
        Route::get('/orders', [MercadoLibreController::class, 'orders'])->name('orders');
        Route::get('/preguntas', [MercadoLibreController::class, 'viewPreguntas'])->name('preguntas');
        Route::get('/flex', [MercadoLibreController::class, 'flexOrders'])->name('flex');
        Route::get('/catalogo', [MercadoLibreController::class, 'publicaciones'])->name('publicaciones');
        Route::get('/etiquetas', [MercadoLibreController::class, 'etiquetas'])->name('etiquetas');
        Route::post('/shipment-labels-bulk', [MercadoLibreController::class, 'downloadLabelsBulk'])->name('labels.bulk');
        Route::post('/sync-orders', [MercadoLibreController::class, 'syncOrders'])->name('sync-orders');
        Route::get('/sync-status', [MercadoLibreController::class, 'syncStatus'])->name('sync-status');
        Route::get('/notifications', [MercadoLibreController::class, 'getNotifications'])->name('notifications');
        Route::post('/answer', [MercadoLibreController::class, 'answerQuestion'])->name('answer');
        Route::get('/shipment-label/{order_id}', [MercadoLibreController::class, 'downloadLabel'])->name('label');
        Route::post('/toggle-flex', [MercadoLibreController::class, 'toggleFlexForItem'])->name('toggle-flex');
    });
    Route::get('/configuracion/mercadolibre/auth', [MercadoLibreController::class, 'authorize'])->name('ml.auth');
    Route::get('/configuracion/mercadolibre/callback', [MercadoLibreController::class, 'callback'])->name('ml.callback');

    Route::prefix('reclamos-plataforma')->name('reclamos.')->group(function () {
        Route::get('/', [ReclamoPlataformaController::class, 'index'])->name('index');
        Route::get('/historia', [ReclamoPlataformaController::class, 'historia'])->name('historia');
        Route::get('/search-ajax', [ReclamoPlataformaController::class, 'searchAjax'])->name('search-ajax');
        Route::get('/create', [ReclamoPlataformaController::class, 'create'])->name('create');
        Route::post('/store', [ReclamoPlataformaController::class, 'store'])->name('store');
        Route::get('/edit/{id}', [ReclamoPlataformaController::class, 'edit'])->name('edit');
        Route::post('/update/{id}', [ReclamoPlataformaController::class, 'update'])->name('update');
        Route::post('/seguimiento/{id}', [ReclamoPlataformaController::class, 'addSeguimiento'])->name('seguimiento.add');
        Route::post('/diagnostico/{id}', [ReclamoPlataformaController::class, 'addDiagnostico'])->name('diagnostico.add');
        Route::get('/reporte/{id}', [ReclamoPlataformaController::class, 'reportePdf'])->name('reporte.pdf');
    });

    Route::get('/web', [PublicidadController::class, 'index'])->name('publicidad');
    Route::get('/web/empresa/{idEmpresa}', [PublicidadController::class, 'empresa'])->name('empresa-publicidad');
    Route::post('/web/updatepublicacion', [PublicidadController::class, 'updatePublicaion'])->name('updatepublicacion');

    Route::get('/registro-publicaciones/buscar', [PublicacionController::class, 'buscar'])->name('buscar-publicaciones');
    Route::get('/registro-publicaciones/{date}', [PublicacionController::class, 'index'])->name('publicaciones');
    Route::get('/crear-publicacion/{idPlataforma}', [PublicacionController::class, 'create'])->name('createpublicacion');
    Route::post('/insert-publicacion', [PublicacionController::class, 'insertPublicacion'])->name('insertpublicacion');
    Route::post('/update-estado-publicacion', [PublicacionController::class, 'updateEstado'])->name('update-estado-publicacion');
    Route::get('/searchpublicacion', [PublicacionController::class, 'searchPublicacion'])->name('searchpublicacion');

    Route::get('/clientes', [ClienteController::class, 'index'])->name('clientes');
    Route::get('/cliente/searchcliente', [ClienteController::class, 'searchCliente'])->name('searchcliente');
    Route::get('/cliente/consultar-ruc/{ruc}', [ClienteController::class, 'consultarRuc'])->name('cliente.consultarRuc');
    Route::get('/cliente/consultar-dni/{dni}', [ClienteController::class, 'consultarDni'])->name('cliente.consultarDni');
    Route::get('/tipo-cambio', [ConfigCalculosController::class, 'consultarTipoCambio'])->name('tipo-cambio.consultar');
    Route::post('/cliente/create', [ClienteController::class, 'createCliente'])->name('createcliente');
    Route::post('/cliente/update/{id}', [ClienteController::class, 'updateCliente'])->name('updatecliente');

    //Configuracion-WEB
    Route::get('/configuracion/web', [ConfigWebController::class, 'web'])->name('configweb');
    Route::post('/configuracion/updatecorreos', [ConfigWebController::class, 'updateCorreos'])->name('updatecorreos');
    Route::post('/configuracion/updateclavedeltron', [ConfigWebController::class, 'updateClaveDeltron'])->name('updateclavedeltron');
    Route::post('/configuracion/updatecuentasbancarias', [ConfigWebController::class, 'updateCuentasBancarias'])->name('updatecuentasbancarias');
    Route::post('/configuracion/insertcuentasbancarias', [ConfigWebController::class, 'insertCuentasBancarias'])->name('insertcuentasbancarias');
    Route::post('/configuracion/insertmetodopago', [ConfigWebController::class, 'insertMetodoPago'])->name('insertmetodopago');
    Route::post('/configuracion/inserttipometodopago', [ConfigWebController::class, 'insertTipoMetodoPago'])->name('inserttipometodopago');
    Route::post('/configuracion/updatemetodopago', [ConfigWebController::class, 'updateMetodoPago'])->name('updatemetodopago');
    Route::post('/configuracion/updatetipometodopago', [ConfigWebController::class, 'updateTipoMetodoPago'])->name('updatetipometodopago');

    //Configuracion-CALCULOS
    Route::get('/configuracion/calculos', [ConfigCalculosController::class, 'calculos'])->name('configcalculos');
    Route::post('/configuracion/updatecalculos', [ConfigCalculosController::class, 'updateCalculos'])->name('updatecalculos');
    Route::post('/configuracion/updateCalculosTasaFija', [ConfigCalculosController::class, 'updateCalculosTasaFija'])->name('updateCalculosTasaFija');
    Route::post('/configuracion/updatecomision', [ConfigCalculosController::class, 'updateComision'])->name('updatecomision');
    Route::post('/configuracion/aplicarcomisionuniforme', [ConfigCalculosController::class, 'aplicarComisionUniforme'])->name('aplicarcomisionuniforme');
    Route::post('/configuracion/createcomisionplataforma', [ConfigCalculosController::class, 'createComisionPlataforma'])->name('createcomisionplataforma');
    Route::post('/configuracion/deletecomisionplataforma', [ConfigCalculosController::class, 'deleteComisionPlataforma'])->name('deletecomisionplataforma');
    Route::post('/configuracion/tipo-cambio', [ConfigCalculosController::class, 'cambiarTipoCambio'])->name('configuracion.tipoCambio');

    //Configuracion-COMISIONES PLATAFORMAS (NUEVAS REGLAS)
    Route::get('/configuracion/comisiones', [\App\Http\Controllers\ReglaComisionController::class, 'index'])->name('comisiones.index');
    Route::post('/configuracion/comisiones', [\App\Http\Controllers\ReglaComisionController::class, 'store'])->name('comisiones.store');
    Route::put('/configuracion/comisiones/{id}', [\App\Http\Controllers\ReglaComisionController::class, 'update'])->name('comisiones.update');
    Route::delete('/configuracion/comisiones/{id}', [\App\Http\Controllers\ReglaComisionController::class, 'destroy'])->name('comisiones.destroy');

    Route::post('/configuracion/tarifas-envio', [\App\Http\Controllers\ReglaComisionController::class, 'storeTarifa'])->name('tarifas-envio.store');
    Route::put('/configuracion/tarifas-envio/{id}', [\App\Http\Controllers\ReglaComisionController::class, 'updateTarifa'])->name('tarifas-envio.update');
    Route::delete('/configuracion/tarifas-envio/{id}', [\App\Http\Controllers\ReglaComisionController::class, 'destroyTarifa'])->name('tarifas-envio.destroy');



    //Configuracion-PRODUCTOS
    Route::get('/configuracion/productos', [ConfigProductosController::class, 'productos'])->name('configproductos');

    //Configuracion-PEDIDOS WEB y ALERTAS
    Route::get('/configuracion/pedidos-web', [ConfigAlertasController::class, 'pedidosWeb'])->name('configpedidosweb');
    Route::post('/configuracion/pedidos-web/{id}/estado', [ConfigAlertasController::class, 'updatePedidoWebEstado'])->name('updatepedidowebestado');
    Route::get('/api/check-new-orders', [HomeController::class, 'checkNewOrders'])->middleware('throttle:api')->name('checkNewOrders');
    Route::post('/configuracion/alerta/{id}/estado', [ConfigAlertasController::class, 'updateAlertaEstado'])->name('updatealertaestado');
    Route::post('/configuracion/alerta/crear', [ConfigAlertasController::class, 'crearAlertaManual'])->name('crearalertamanual');
    Route::post('/configuracion/alerta/ejecutar-bot', [ConfigAlertasController::class, 'ejecutarBotPrecios'])->name('ejecutarbotprecios');
    Route::get('/configuracion/alerta/bot-log', [ConfigAlertasController::class, 'verLogBot'])->name('verlogbot');
    Route::post('/configuracion/vigilado/add', [ConfigAlertasController::class, 'addVigilado'])->name('addvigilado');
    Route::get('/configuracion/vigilado/delete/{id}', [ConfigAlertasController::class, 'deleteVigilado'])->name('deletevigilado');
    Route::post('/configuracion/insertmarca', [ConfigProductosController::class, 'createMarcaProducto'])->name('insertmarca');
    Route::post('/configuracion/insertgrupo', [ConfigProductosController::class, 'createGrupoProducto'])->name('insertgrupo');
    Route::post('/configuracion/updategrupo', [ConfigProductosController::class, 'updateGrupoProducto'])->name('updategrupo');
    Route::patch('/configuracion/grupo/{id}/toggle-pack', [ConfigProductosController::class, 'toggleEsPack'])->name('grupo.toggle.pack');
    Route::post('/configuracion/insertcategoria', [ConfigProductosController::class, 'createCategoriaProducto'])->name('insertcategoria');
    Route::post('/configuracion/updatecategoria', [ConfigProductosController::class, 'updateCategoriaProducto'])->name('updatecategoria');

    Route::post('/configuracion/insertmapper', [ConfigProductosController::class, 'insertMapper'])->name('insert_mapper');
    Route::delete('/configuracion/deletemapper/{id}', [ConfigProductosController::class, 'deleteMapper'])->name('delete_mapper');

    //Configuracion-ESPECIFICACIONES
    Route::get('/configuracion/especificacionesxgeneral', [ConfigEspecificacionesController::class, 'especificacionesGeneral'])->name('configespecificacionesgeneral');
    Route::get('/configuracion/especificaciones/{idCategoria}', [ConfigEspecificacionesController::class, 'especificaciones'])->name('configespecificaciones');
    Route::get('/configuracion/especificacionesxgrupo/{idCategoria}', [ConfigEspecificacionesController::class, 'especificacionesGrupo'])->name('configespecificacionesxgrupo');
    Route::post('/configuracion/insertcaracteristicaxgrupo', [ConfigEspecificacionesController::class, 'insertCaracteristicaXGrupo'])->name('insertcaracteristicaxgrupo');
    Route::post('/configuracion/deletecaracteristicaxgrupo', [ConfigEspecificacionesController::class, 'deleteCaracteristicaXGrupo'])->name('deletecaracteristicaxgrupo');
    Route::post('/configuracion/createcaracteristica', [ConfigEspecificacionesController::class, 'createCaracteristica'])->name('createcaracteristica');
    Route::post('/configuracion/updatecaracteristica', [ConfigEspecificacionesController::class, 'updateCaracteristica'])->name('updatecaracteristica');
    Route::post('/configuracion/removesugerencia', [ConfigEspecificacionesController::class, 'removeSugerencia'])->name('removesugerencia');

    //Configuracion-INVENTARIO
    Route::get('/configuracion/inventario', [ConfigInventarioController::class, 'inventario'])->name('configinventario');
    Route::post('/configuracion/createalamcen', [ConfigInventarioController::class, 'createAlmacen'])->name('createalmacen');
    Route::post('/configuracion/createubicacion', [ConfigInventarioController::class, 'createUbicacionAlmacen'])->name('createubicacion');
    Route::post('/configuracion/updateubicacion/{id}', [ConfigInventarioController::class, 'updateUbicacionAlmacen'])->name('updateubicacion');
    Route::post('/configuracion/deleteubicacion/{id}', [ConfigInventarioController::class, 'deleteUbicacionAlmacen'])->name('deleteubicacion');
    Route::post('/configuracion/addfila', [ConfigInventarioController::class, 'addFila'])->name('addfila');
    Route::get('/configuracion/deletefila/{id}', [ConfigInventarioController::class, 'deleteFila'])->name('deletefila');
    Route::post('/configuracion/createproveedor', [ConfigInventarioController::class, 'createProveedor'])->name('createproveedor');

    Route::get('/generateSerialPdf/{idDocumento}', [PdfController::class, 'generateSerialPdf'])->name('generarSeriesPdf');
    Route::get('/pdf/serialbyproduct/{idProducto}/{idAlmacen?}', [PdfController::class, 'seriesByProductPdf'])->name('seriesXProducto');
    Route::get('/pdf/producto-series/{idProducto}/{idAlmacen}', [PdfController::class, 'productoSeriesPdf'])->name('pdf.producto.series');
    Route::get('/reporte/stock/{idAlmacen}', [PdfController::class, 'reportStockPdf'])->name('reportealmacen');
    Route::get('/reporte/estante/{idUbicacion}', [PdfController::class, 'reportEstantePdf'])->name('reporteestante');
    Route::get('/pdf/garantia/{idGarantia}', [PdfController::class, 'garantiaPdf'])->name('garantiaPdf');
    Route::post('/tipos-licencia', [LicenciaController::class, 'storeTipoLicencia'])->name('tiposLicencia.store');
    Route::get('/tipos-licencia/all', [LicenciaController::class, 'getAllTipos'])->name('tiposLicencia.all');
    Route::post('/tipos-licencia/toggle', [LicenciaController::class, 'toggleTipoEstado'])->name('tiposLicencia.toggle');
    Route::post(
        '/licencias/confirmar-importacion',
        [LicenciaController::class, 'confirmarImportacion']
    )->name('licencias.confirmar.importacion');

    Route::get(
        '/licencias/importar',
        [LicenciaController::class, 'vistaImportar']
    )->name('licencias.importar.vista');
    Route::post(
        '/licencias/importar-excel',
        [LicenciaController::class, 'importarExcel']
    )->name('licencias.importar.excel');
    // Ruta para verificar clave duplicada
    Route::post('/verificar-serial-recuperada', function (Request $request) {
        $serial = $request->input('serial_recuperada');

        // Buscar en la tabla correcta
        $existe = DB::table('licencias_recuperadas')
            ->where('serial_recuperada', $serial)
            ->exists();

        return response()->json([
            'existe' => $existe
        ]);
    });

    // Ruta para verificar clave duplicada
    Route::post('/verificar-clave-duplicada', function (Request $request) {
        $claveKey = $request->input('clave_key');

        // Verificar si la clave ya existe en la tabla licencias_usadas
        $existe = DB::table('licencias_usadas')
            ->where('clave_key', $claveKey)
            ->exists();

        return response()->json([
            'existe' => $existe,
            'clave' => $claveKey
        ]);
    })->name('verificar.clave.duplicada');
});

Route::middleware(['validate.session'])->prefix('licencias')->name('licencias.')->group(function () {

    // Mostrar listado
    Route::get('/', [LicenciaController::class, 'index'])->name('index');

    // Formulario de registro
    Route::get('/create', [LicenciaController::class, 'create'])->name('create');

    // Guardar licencia nueva
    Route::post('/store', [LicenciaController::class, 'store'])->name('store');

    // Formulario de cambio de estado
    Route::get('/{serial}/estado/{nuevoEstado}', [LicenciaController::class, 'showFormularioEstado'])
        ->name('showFormularioEstado');

    // Guardar cambio de estado
    Route::post('/{serial}/cambiar-estado', [LicenciaController::class, 'cambiarEstado'])
        ->name('cambiar_estado');

    //Plantilla en ecxel
    Route::get('/plantilla-excel', [LicenciaController::class, 'descargarPlantilla'])
        ->name('plantilla_excel');

    //Licencias Usadas
    Route::get('/usadas', [LicenciaController::class, 'usadas'])->name('usadas');
    //Licencias Usadas
    Route::get('/defectuosas', [LicenciaController::class, 'defectuosas'])->name('defectuosas');
    //Licencias Recuperadas
    Route::get('/recuperadas', [LicenciaController::class, 'recuperadas'])->name('recuperadas');
});
