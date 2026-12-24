<?php

namespace App\Http\Controllers\Productos;

use App\Http\Controllers\Controller;
use App\Models\Catalogo\DetalleProducto;
use App\Models\Catalogo\Producto;
use App\Models\Catalogo\ProductoVarianteConfig;
use App\Models\Inventario\Almacen;
use App\Models\Inventario\Inventario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\HeaderServiceInterface;
use App\Services\CalculadoraServiceInterface;
use App\Models\Catalogo\GrupoProducto;
use App\Models\Catalogo\MarcaProducto;
use App\Services\ProductoServiceInterface;
use Exception;

class ProductoController extends Controller
{
    protected $headerService;
    protected $calculadoraService;
    protected $productoService;

    public function __construct(
        HeaderServiceInterface $headerService,
        CalculadoraServiceInterface $calculadoraService,
        ProductoServiceInterface $productoService
    ) {
        $this->headerService = $headerService;
        $this->calculadoraService = $calculadoraService;
        $this->productoService = $productoService;
    }

    public function index($idCategory, $idGrupo, Request $request)
    {
        //variables de la cabecera
        $userModel = $this->headerService->getModelUser();

        //variables del controlador
        foreach ($userModel->Accesos as $acceso) {
            if ($acceso->idVista == 2) {
                // Obtener datos comunes
                $productos = $this->productoService->getAllProductsByColumn('idGrupo', decrypt($idGrupo), 15, $request->query('filtro'))->appends($request->all());
                $almacenes = \App\Models\Inventario\Almacen::with('Ubicaciones')->get();

                // Si es petición AJAX (paginación o filtro)
                if ($request->query('page') || $request->query('filtro')) {
                    $view = view('components.lista_producto', [
                        'productos' => $productos,
                        'container' => $request->query('container'),
                        'almacenes' => $almacenes,
                        'tc' => $this->calculadoraService->getTasaCambio()
                    ])->render();

                    // Limpiar posibles caracteres UTF-8 mal formados de la base de datos
                    $view = mb_convert_encoding($view, 'UTF-8', 'UTF-8');

                    return response()->json(['html' => $view]);
                }

                // Carga inicial completa de la página
                $grupo = $this->productoService->getOneLabelGrupo(decrypt($idGrupo));
                $grupos = $this->productoService->getAllLabelGrupoXCategory(decrypt($idCategory));
                $categoria = $this->productoService->getOneLabelCategory(decrypt($idCategory));
                $categorias = $this->productoService->getAllLabelCategory();

                $filtros = [
                    'marcas' => $this->productoService->filtroMarcas('idGrupo', decrypt($idGrupo)),
                    'estados' => $this->productoService->filtroEstados('idGrupo', decrypt($idGrupo))
                ];



                return view('productos.productos', [
                    'user' => $userModel,
                    'grupos' => $grupos,
                    'categorias' => $categorias,
                    'grupo' => $grupo,
                    'productos' => $productos,
                    'categoria' => $categoria,
                    'almacenes' => $almacenes,
                    'tc' => $this->calculadoraService->getTasaCambio(),
                    'filtros' => $filtros
                ]);
            }
        }
        $this->headerService->sendFlashAlerts('Acceso denegado', 'No tienes permiso para ingresar a esta pestaña', 'warning', 'btn-danger');
        return redirect()->route('dashboard', ['user' => $userModel]);
    }
    public function update($idProducto)
    {
        //variables de la cabecera
        $userModel = $this->headerService->getModelUser();

        //variables del controlador
        foreach ($userModel->Accesos as $acceso) {
            if ($acceso->idVista == 2) {
                $producto = $this->productoService->getOneProductByColumn('idProducto', $this->resolverIdProducto($idProducto));
                $marcas = $this->productoService->getAllLabelMarca();
                $proveedor = $this->productoService->getAllLabelProveedor();
                $grupos = $this->productoService->getAllLabelGrupo();
                $almacenes = \App\Models\Inventario\Almacen::with('Ubicaciones')->get();

                $tcSunat = (float)$this->calculadoraService->getTasaCambio();
                $esProductoReemplazable = $this->productoService->esReemplazable($producto);
                $motivoReemplazo = $this->productoService->getMotivoReemplazo($producto);

                return view('productos.producto', [
                    'user' => $userModel,
                    'producto' => $producto,
                    'marcas' => $marcas,
                    'proveedor' => $proveedor,
                    'grupos' => $grupos,
                    'almacenes' => $almacenes,
                    'tc' => $tcSunat,
                    'igv' => $this->calculadoraService->getIgv(),
                    'tasaFija' => $this->calculadoraService->getTasaFija()->tasaCambio,
                    'esProductoReemplazable' => $esProductoReemplazable,
                    'motivoReemplazo' => $motivoReemplazo,
                ]);
            }
        }
        $this->headerService->sendFlashAlerts('Acceso denegado', 'No tienes permiso para ingresar a esta pestaña', 'warning', 'btn-danger');
        return redirect()->route('dashboard', ['user' => $userModel]);
    }

    public function create(Request $request)
    {
        //variables de la cabecera
        $userModel = $this->headerService->getModelUser();

        //variables del controlador
        foreach ($userModel->Accesos as $acceso) {
            if ($acceso->idVista == 2) {
                //llamamos a los services
                $marcas = $this->productoService->getAllLabelMarca();
                $grupos = $this->productoService->getAllLabelGrupo();
                $proveedor = $this->productoService->getAllLabelProveedor();
                $almacenes = \App\Models\Inventario\Almacen::with('Ubicaciones')->get();
                $categorias = $this->productoService->getAllLabelCategory();
                $tipos = app(\App\Services\ConfiguracionServiceInterface::class)->getAllTipoProductos();

                $latestProductCodes = $this->productoService->getLastCodesProducts();

                $productoCopiar = null;
                if ($request->has('copy_from')) {
                    $productoCopiar = $this->productoService->getOneProductByColumn('idProducto', $request->copy_from);
                }

                $productoReemplazar = null;
                if ($request->filled('replace_id')) {
                    $candReplace = Producto::find((int) $request->input('replace_id'));
                    if ($candReplace && $candReplace->esReemplazable()) {
                        $productoReemplazar = $candReplace;
                    }
                }

                $deltronData = null;
                $deltronMarcaId = null;
                if ($request->has('from_deltron')) {
                    $deltronSku = trim($request->input('from_deltron'));
                    if (!empty($deltronSku)) {
                        try {
                            $deltronService = app(\App\Services\Deltron\DeltronApiService::class);
                            $deltronData = $deltronService->getOrFetchFichaSku($deltronSku);
                            if ($deltronData) {
                                if (empty($deltronData['descripcion_completa'])) {
                                    $descBase = \App\Services\Deltron\DeltronApiService::cleanDeltronText($deltronData['descripcion_larga'] ?? ($deltronData['descripcion_corta'] ?? ''));
                                    $specsBase = \App\Services\Deltron\DeltronApiService::parseSpecsHtmlToText($deltronData['specs_html'] ?? '');
                                    if (!empty($descBase) && !empty($specsBase)) {
                                        $deltronData['descripcion_completa'] = $descBase . "\n\n" . $specsBase;
                                    } elseif (!empty($specsBase)) {
                                        $deltronData['descripcion_completa'] = $specsBase;
                                    } else {
                                        $deltronData['descripcion_completa'] = $descBase;
                                    }
                                }

                                $deltronData['modelo_real'] = \App\Services\Deltron\DeltronTextHelper::formatearModeloSiLaptop(
                                    !empty($deltronData['modelo_real'])
                                        ? $deltronData['modelo_real']
                                        : \App\Services\Deltron\DeltronTextHelper::extraerModeloDesdeItem($deltronData),
                                    $deltronData
                                );

                                if (!empty($deltronData['brand_name'])) {
                                    $brandSearch = trim($deltronData['brand_name']);
                                    $matchedMarca = MarcaProducto::where('nombreMarca', 'LIKE', "%{$brandSearch}%")->first();
                                    if ($matchedMarca) {
                                        $deltronMarcaId = $matchedMarca->idMarca;
                                    }
                                }

                                // Extraer imagenes de Deltron (800x800)
                                $deltronImages = [];
                                if (!empty($deltronData['images']['carrusel']) && is_array($deltronData['images']['carrusel'])) {
                                    foreach ($deltronData['images']['carrusel'] as $imgItem) {
                                        $imgUrl = is_array($imgItem) ? ($imgItem['url'] ?? '') : (is_string($imgItem) ? $imgItem : '');
                                        if ($imgUrl && !str_contains($imgUrl, 'blanco.jpg')) {
                                            $deltronImages[] = $imgUrl;
                                        }
                                    }
                                }
                                if (empty($deltronImages) && !empty($deltronData['images']['listado'])) {
                                    $listadoUrl = $deltronData['images']['listado'];
                                    if (!str_contains($listadoUrl, 'blanco.jpg')) {
                                        $deltronImages[] = $listadoUrl;
                                    }
                                }
                            }
                        } catch (\Exception $e) {
                            \Log::warning('No se pudo cargar ficha Deltron en create: ' . $e->getMessage());
                        }
                    }
                }

                return view('productos.partials.createproducto', [
                    'user' => $userModel,
                    'marcas' => $marcas,
                    'grupos' => $grupos,
                    'categorias' => $categorias,
                    'tipos' => $tipos,
                    'proveedor' => $proveedor,
                    'almacenes' => $almacenes,
                    'codigos' => $latestProductCodes,
                    'tc' => $this->calculadoraService->getTasaCambio(),
                    'igv' => $this->calculadoraService->getIgv(),
                    'tasaFija' => $this->calculadoraService->getTasaFija()->tasaCambio,
                    'productoCopiar' => $productoCopiar,
                    'productoReemplazar' => $productoReemplazar,
                    'deltronData' => $deltronData,
                    'deltronMarcaId' => $deltronMarcaId,
                    'deltronImages' => $deltronImages ?? []
                ]);
            }
        }
        $this->headerService->sendFlashAlerts('Acceso denegado', 'No tienes permiso para ingresar a esta pestaña', 'warning', 'btn-danger');
        return redirect()->route('dashboard', ['user' => $userModel]);
    }

    public function toggleStatus(Request $request)
    {
        $request->validate([
            'idProducto' => 'required|integer',
            'status' => 'required|boolean'
        ]);

        $producto = \App\Models\Catalogo\Producto::with(['Inventario', 'Inventario_Proveedor'])->find($request->idProducto);
        if (!$producto) {
            return response()->json(['success' => false, 'message' => 'Producto no encontrado'], 404);
        }

        if ($request->status) {
            $nuevoEstado = 'DISPONIBLE';
            if ($producto->Inventario_Proveedor && $producto->Inventario_Proveedor->stock == 0) {
                $producto->Inventario_Proveedor->stock = 1;
                $producto->Inventario_Proveedor->save();
            }
        } else {
            // Verificar si tiene stock fisico o de proveedor
            $stockFisico = $producto->Inventario ? $producto->Inventario->sum('stock') : 0;
            $stockProv = $producto->Inventario_Proveedor ? $producto->Inventario_Proveedor->stock : 0;
            $tieneStock = ($stockFisico + $stockProv) > 0;

            // Si tiene stock pero el usuario lo desactiva, pasa a DESCONTINUADO
            // Si no tiene stock (esta en 0), pasa a AGOTADO
            $nuevoEstado = $tieneStock ? 'DESCONTINUADO' : 'AGOTADO';
        }

        $producto->estadoProductoWeb = $nuevoEstado;
        $producto->save();
        $producto->invalidarCacheWeb();

        return response()->json([
            'success' => true,
            'estado' => $nuevoEstado,
            'stock_proveedor' => $producto->Inventario_Proveedor ? $producto->Inventario_Proveedor->stock : null,
            'message' => 'El estado se ha actualizado a ' . $nuevoEstado
        ]);
    }



    public function details($idProducto)
    {
        //variables de la cabecera
        $userModel = $this->headerService->getModelUser();

        //variables del controlador
        foreach ($userModel->Accesos as $acceso) {
            if ($acceso->idVista == 2) {
                $producto = $this->productoService->getOneProductByColumn('idProducto', $idProducto);
                $grupo = $this->productoService->getOneLabelGrupo($producto->idGrupo);

                // Autocorrección de color si tenía el fallback genérico 'Negro' pero el título especifica otro color
                $carColor = \App\Models\Catalogo\Caracteristicas_Producto::where('idProducto', $producto->idProducto)
                    ->where('idCaracteristica', 14)
                    ->first();
                if ($carColor && $carColor->caracteristicaProducto === 'Negro') {
                    $nombreLower = mb_strtolower($producto->nombreProducto ?? '');
                    if (str_contains($nombreLower, 'platead') || str_contains($nombreLower, 'silver') || str_contains($nombreLower, 'plata')) {
                        $carColor->update(['caracteristicaProducto' => 'Plateado']);
                        $producto->load('Caracteristicas_Producto');
                    } elseif (str_contains($nombreLower, 'blanco') || str_contains($nombreLower, 'white')) {
                        $carColor->update(['caracteristicaProducto' => 'Blanco']);
                        $producto->load('Caracteristicas_Producto');
                    } elseif (str_contains($nombreLower, 'azul') || str_contains($nombreLower, 'blue')) {
                        $carColor->update(['caracteristicaProducto' => 'Azul']);
                        $producto->load('Caracteristicas_Producto');
                    } elseif (str_contains($nombreLower, 'rojo') || str_contains($nombreLower, 'red')) {
                        $carColor->update(['caracteristicaProducto' => 'Rojo']);
                        $producto->load('Caracteristicas_Producto');
                    } elseif (str_contains($nombreLower, 'rosad') || str_contains($nombreLower, 'pink')) {
                        $carColor->update(['caracteristicaProducto' => 'Rosado']);
                        $producto->load('Caracteristicas_Producto');
                    }
                }

                $carGrupos = collect($producto->GrupoProducto->Caracteristicas_Grupo);
                $carProductos = collect($producto->Caracteristicas_Producto);
                $options = $carGrupos->filter(function ($carGrupo) use ($carProductos) {
                    return !$carProductos->contains(function ($carProducto) use ($carGrupo) {
                        return $carGrupo->idCaracteristica == $carProducto->idCaracteristica;
                    });
                });
                return view('createdetails', [
                    'user' => $userModel,
                    'producto' => $producto,
                    'grupo' => $grupo,
                    'options' => $options
                ]);
            }
        }
        $this->headerService->sendFlashAlerts('Acceso denegado', 'No tienes permiso para ingresar a esta pestaña', 'warning', 'btn-danger');
        return redirect()->route('dashboard', ['user' => $userModel]);
    }

    public function searchModelProduct(Request $request)
    {
        $query = $request->input('query');
        if (empty($query)) {
            return response()->json([]);
        }

        $queryBuilder = Producto::query()
            ->where(function ($q) use ($query) {
                $q->where('modelo', 'LIKE', '%' . $query . '%')
                    ->orWhere('nombreProducto', 'LIKE', '%' . $query . '%')
                    ->orWhere('codigoProducto', 'LIKE', '%' . $query . '%')
                    ->orWhere('partNumber', 'LIKE', '%' . $query . '%');
            });

        if ($request->boolean('vendibles', false) || $request->boolean('no_padre', false)) {
            $queryBuilder->where('es_padre', 0);
        }

        if ($request->boolean('solo_padres', false)) {
            $queryBuilder->where('es_padre', 1);
        }

        if ($request->boolean('solo_reemplazables', false)) {
            $queryBuilder->reemplazables();
        }

        if ($request->filled('idGrupo')) {
            $queryBuilder->where('idGrupo', (int) $request->input('idGrupo'));
        }

        if ($request->filled('exclude_padre')) {
            $excludePadreId = (int) $request->input('exclude_padre');
            $queryBuilder->where(function ($q) use ($excludePadreId) {
                $q->whereNull('idProductoPadre')
                    ->orWhere('idProductoPadre', '!=', $excludePadreId);
            });
        }

        $incluirVarianteInfo = $request->boolean('solo_padres', false)
            || $request->boolean('vendibles', false)
            || $request->boolean('no_padre', false);

        if ($incluirVarianteInfo) {
            $queryBuilder->with([
                'DetalleProducto:idProducto,tipo_variante,valor_variante',
                'VarianteConfig:idProducto,ram,almacenamiento',
                'Caracteristicas_Producto' => fn($q) => $q->whereIn('idCaracteristica', [5, 6]),
            ]);
        }

        $results = $queryBuilder->take(20)->get();

        if ($incluirVarianteInfo) {
            $results->transform(function ($item) {
                $detalle = $item->DetalleProducto;
                $config = $item->VarianteConfig;
                $specs = $item->Caracteristicas_Producto->keyBy('idCaracteristica');
                $ram = $config?->ram ?: ($specs->get(5)?->caracteristicaProducto ?: null);
                $alm = $config?->almacenamiento ?: ($specs->get(6)?->caracteristicaProducto ?: null);

                $item->setAttribute('tipo_variante', $detalle?->tipo_variante ?: 'COLOR');
                $item->setAttribute('ram_actual', $ram);
                $item->setAttribute('almacenamiento_actual', $alm);
                return $item;
            });
        }

        return response()->json($results);
    }

    public function searchProduct(Request $request)
    {
        //variables de la cabecera
        $userModel = $this->headerService->getModelUser();
        foreach ($userModel->Accesos as $acceso) {
            if ($acceso->idVista == 2) {
                //variables del controlador
                $input = $request->input('search');
                $productos = $this->productoService->searchProducts($input, 25, $request->query('filtro'));
                $almacenes = \App\Models\Inventario\Almacen::with('Ubicaciones')->get();

                // Obtener marcas filtradas por búsqueda si hay término de búsqueda
                if ($input) {
                    $marcasFiltradas = $this->productoService->getMarcasBySearch($input);
                } else {
                    $marcasFiltradas = $this->productoService->getAllLabelMarca();
                }

                if ($request->query('page') || $request->query('filtro')) {
                    // Obtener marcas filtradas también para la paginación AJAX
                    if ($input) {
                        $marcasFiltradas = $this->productoService->getMarcasBySearch($input);
                    } else {
                        $marcasFiltradas = $this->productoService->getAllLabelMarca();
                    }

                    $view = view('components.lista_producto', [
                        'productos' => $productos,
                        'container' => $request->query('container'),
                        'almacenes' => $almacenes,
                        'marcas' => $marcasFiltradas,
                        'tc' => $this->calculadoraService->getTasaCambio()
                    ])->render();

                    $view = mb_convert_encoding($view, 'UTF-8', 'UTF-8');
                    return response()->json(['html' => $view]);
                }
                $filtros = [
                    'marcas' => $marcasFiltradas,
                    'estados' => Producto::select('estadoProductoWeb')->whereNotNull('estadoProductoWeb')->distinct()->get()
                ];

                return view('buscarproducto', [
                    'user' => $userModel,
                    'productos' => $productos,
                    'tc' => $this->calculadoraService->getTasaCambio(),
                    'filtros' => $filtros,
                    'almacenes' => $almacenes
                ]);
            }
        }
        $this->headerService->sendFlashAlerts('Acceso denegado', 'No tienes permiso para ingresar a esta pestaña', 'warning', 'btn-danger');
        return redirect()->route('dashboard', ['user' => $userModel]);
    }

    public function createDetails(Request $request)
    {
        $userModel = $this->headerService->getModelUser();
        foreach ($userModel->Accesos as $acceso) {
            if ($acceso->idVista == 2) {
                $arrayProduct = array();
                $arrayProveedor = array();

                $nombre = $request->input('name');
                if ($nombre && str_starts_with($nombre, 'B64:')) {
                    $nombre = base64_decode(substr($nombre, 4));
                }

                $upc = $request->input('upc');
                $modelo = $request->input('modelo');
                $partnumber = $request->input('partnumber');
                $garantia = $request->input('garantia');
                $marca = $request->input('marca');
                $grupo = $request->input('grupo');
                $estado = $request->input('estado');
                $stockproveedor = $request->input('stockproveedor');
                $proveedor = $request->input('proveedor');

                $descripcion = $request->input('desc');
                if ($descripcion && str_starts_with($descripcion, 'B64:')) {
                    $descripcion = base64_decode(substr($descripcion, 4));
                }

                $codigo = $request->input('codigo');
                $tipoprecio = $request->input('tipoprecio');
                $stockminimo = $request->input('stockminimo');
                $video1 = $request->input('video1');
                $video2 = $request->input('video2');
                $tc_fijo = $request->input('tc_fijo');

                // Obtener ID de videos
                $videoId1 = $this->productoService->getYoutubeVideoId($video1);
                $videoId2 = $this->productoService->getYoutubeVideoId($video2);


                if (!empty($tipoprecio)) {
                    $inputPrecio = $request->input('precio') ?? 0;
                    $inputGanancia = $request->input('ganancia') ?? 0;

                    if ($tipoprecio == 'SOL') {
                        $usar_tc_fijo_submit = $request->boolean('usar_tc_fijo');
                        $tc_fijo_submit = $request->input('tc_fijo');

                        if ($usar_tc_fijo_submit) {
                            $tcAUsar = $this->calculadoraService->getTasaCambio(); // SUNAT
                        } else {
                            if (!empty($tc_fijo_submit) && $tc_fijo_submit > 0) {
                                $tcAUsar = $tc_fijo_submit; // Personalizado
                            } else {
                                $tcAUsar = $this->calculadoraService->getTasaFija()->tasaCambio; // Global Fijo
                            }
                        }

                        $precio = $inputPrecio / $tcAUsar;
                        $ganancia = $inputGanancia / $tcAUsar;
                    } else {
                        $precio = $inputPrecio;
                        $ganancia = $inputGanancia;
                    }
                } else {
                    $precio = 0;
                    $ganancia = 0;
                }

                $replaceId = $request->filled('replace_id') ? (int) $request->input('replace_id') : null;

                if (isset($nombre, $upc, $modelo, $partnumber)) {
                    $validateNombre = Producto::where('nombreProducto', $nombre)
                        ->when($replaceId, fn($q) => $q->where('idProducto', '!=', $replaceId))
                        ->first();
                    $validateUpc = Producto::where('UPC', $upc)
                        ->when($replaceId, fn($q) => $q->where('idProducto', '!=', $replaceId))
                        ->first();
                    $validateModelo = $this->productoService->existsByModelo($modelo, $replaceId);
                    $validatePartNumber = Producto::where('partNumber', $partnumber)
                        ->when($replaceId, fn($q) => $q->where('idProducto', '!=', $replaceId))
                        ->first();
                } else {
                    $this->headerService->sendFlashAlerts('Error en los datos', 'Revisa los campos enviados', 'error', 'btn-danger');
                    return back()->withInput();
                }

                $switchupc = false;

                if ($upc == 0) {
                    $switchupc = true;
                } else {
                    if (empty($validateUpc)) {
                        $switchupc = true;
                    } else {
                        $switchupc = false;
                    }
                }

                if ($partnumber == 0) {
                    $switchPartNumber = true;
                } else {
                    if (empty($validatePartNumber)) {
                        $switchPartNumber = true;
                    } else {
                        $switchPartNumber = false;
                    }
                }

                if (!empty($codigo)) {
                    if (!empty($validateNombre)) {
                        $this->headerService->sendFlashAlerts('Titulo existente', 'Ya se encuentra registrado', 'info', 'btn-warning');
                        return back()->withInput();
                    } else if (!$switchupc) {
                        $this->headerService->sendFlashAlerts('UPC existente', 'Ya se encuentra registrado', 'info', 'btn-warning');
                        return back()->withInput();
                    } else if (!empty($validateModelo)) {
                        $this->headerService->sendFlashAlerts('Modelo existente', 'Ya se encuentra registrado', 'info', 'btn-warning');
                        return back()->withInput();
                    } else if (!$switchPartNumber) {
                        $this->headerService->sendFlashAlerts('Part number existente', 'Ya se encuentra registrado', 'info', 'btn-warning');
                        return back()->withInput();
                    } else {
                        $idProducto = 0;
                        try {
                            try {
                                $img1 = null;
                                $img2 = null;
                                $img3 = null;
                                $img4 = null;

                                if ($request->hasFile('imgone')) {
                                    $img1 = $request->file('imgone');
                                } elseif ($request->filled('deltron_img1')) {
                                    $img1 = $request->input('deltron_img1');
                                }

                                if ($request->hasFile('imgtwo')) {
                                    $img2 = $request->file('imgtwo');
                                } elseif ($request->filled('deltron_img2')) {
                                    $img2 = $request->input('deltron_img2');
                                }

                                if ($request->hasFile('imgtree')) {
                                    $img3 = $request->file('imgtree');
                                } elseif ($request->filled('deltron_img3')) {
                                    $img3 = $request->input('deltron_img3');
                                }

                                if ($request->hasFile('imgfour')) {
                                    $img4 = $request->file('imgfour');
                                } elseif ($request->filled('deltron_img4')) {
                                    $img4 = $request->input('deltron_img4');
                                }

                                $arrayProduct['nombreProducto'] = $nombre;
                                $arrayProduct['codigoProducto'] = $codigo;
                                $arrayProduct['UPC'] = $upc;
                                $arrayProduct['partNumber'] = $partnumber;
                                $arrayProduct['idMarca'] = $marca;
                                $arrayProduct['idGrupo'] = $grupo;
                                $arrayProduct['modelo'] = $modelo;
                                $arrayProduct['precioDolar'] = $precio;
                                $arrayProduct['gananciaExtra'] = $ganancia;
                                $arrayProduct['garantia'] = $garantia;
                                $arrayProduct['descripcionProducto'] = $descripcion;
                                $arrayProduct['estadoProductoWeb'] = $estado;
                                $arrayProduct['stockMin'] = $stockminimo;
                                //Usar tasa de cambio
                                $arrayProduct['usar_tc_fijo'] = $request->boolean('usar_tc_fijo');
                                $arrayProduct['tc_fijo'] = $tc_fijo;

                                //Videos
                                $arrayProduct['video1_url'] = $videoId1;
                                $arrayProduct['video2_url'] = $videoId2;



                                $arrayProveedor['stock'] = $stockproveedor;
                                $arrayProveedor['idProveedor'] = $proveedor;

                                if ($replaceId) {
                                    $success = $this->productoService->replaceProduct($replaceId, $arrayProduct, $arrayProveedor, $img1, $img2, $img3, $img4);
                                } else {
                                    $success = $this->productoService->insertProduct($arrayProduct, $arrayProveedor, $img1, $img2, $img3, $img4);
                                }
                                $idProducto = $success;

                                if ($request->has('mostrarPrecioWeb') || $request->has('precio_pase') || $request->has('solo_venta_online') || $request->has('plazo_entrega_online') || $request->has('teclado_ingles')) {
                                    $mostrarWeb = $request->input('mostrarPrecioWeb') == '1' ? true : false;
                                    $precioPase = $request->input('precio_pase') ? floatval($request->input('precio_pase')) : null;
                                    $soloVentaOnline = $request->input('solo_venta_online') == '1' ? true : false;
                                    $plazoEntregaOnline = trim((string) $request->input('plazo_entrega_online', ''));
                                    $plazoEntregaOnline = $plazoEntregaOnline !== '' ? mb_substr($plazoEntregaOnline, 0, 80) : null;
                                    $tecladoIngles = $request->input('teclado_ingles') == '1' ? true : false;

                                    \App\Models\Catalogo\DetalleProducto::updateOrCreate(
                                        ['idProducto' => $idProducto],
                                        [
                                            'mostrarPrecioWeb' => $mostrarWeb,
                                            'precio_pase' => $precioPase,
                                            'solo_venta_online' => $soloVentaOnline,
                                            'plazo_entrega_online' => $soloVentaOnline ? $plazoEntregaOnline : null,
                                            'teclado_ingles' => $tecladoIngles,
                                        ]
                                    );
                                }

                                $this->productoService->validateState($idProducto);

                                // Si provino de Deltron, guardar la vinculación en inventario_proveedor_skus
                                if ($request->filled('deltron_sku')) {
                                    $invProv = \App\Models\Inventario\Inventario_Proveedor::where('idProducto', $idProducto)->first();
                                    if ($invProv) {
                                        \App\Models\Inventario\InventarioProveedorSku::updateOrCreate(
                                            [
                                                'idInventarioProveedor' => $invProv->idInventarioProveedor,
                                                'idProveedor' => 1,
                                            ],
                                            [
                                                'sku_proveedor' => strtoupper(trim($request->input('deltron_sku'))),
                                                'part_number' => $request->input('partnumber') ?: $request->input('deltron_pn'),
                                                'mini_codigo' => $request->input('deltron_mini'),
                                                'precio_b2b' => floatval($request->input('precio')),
                                                'hay_mas' => $request->boolean('deltron_hay_mas', false),
                                            ]
                                        );
                                    }

                                    // Autollenar automáticamente las especificaciones técnicas desde la API de Deltron
                                    try {
                                        $deltronSku = trim($request->input('deltron_sku'));
                                        $prodModel = \App\Models\Catalogo\Producto::find($idProducto);
                                        if ($prodModel && !empty($deltronSku)) {
                                            $specMapper = app(\App\Services\Deltron\DeltronSpecMapperService::class);
                                            $specMapper->llenarEspecificacionesProducto($prodModel, $deltronSku);
                                        }
                                    } catch (\Exception $e) {
                                        \Log::warning('No se pudieron autollenar especificaciones desde Deltron: ' . $e->getMessage());
                                    }
                                }
                            } catch (Exception $e) {
                                \Log::error('Error en insert/validate: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
                                $this->headerService->sendFlashAlerts('Error en la operacion', 'Hubo un error en la transaccion', 'error', 'btn-danger');
                                return back()->withInput();
                            }

                            return redirect()->route('details', ['idProducto' => $idProducto]);
                        } catch (Exception $e) {
                            \Log::error('Error general createDetails: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
                            $this->headerService->sendFlashAlerts('Error en la operacion', 'Hubo un error en la transaccion', 'error', 'btn-danger');
                            return back()->withInput();
                        }
                    }
                } else {
                    $this->headerService->sendFlashAlerts('Generacion Fallida', 'Hubo un error en la generacion del codigo', 'error', 'btn-danger');
                    return back()->withInput();
                }
            }
        }
        $this->headerService->sendFlashAlerts('Acceso denegado', 'No tienes permiso para ingresar a esta pestaña', 'warning', 'btn-danger');
        return redirect()->route('dashboard', ['user' => $userModel]);
    }
    public function obtenerUbicacionHtml($id)
    {
        try {
            $producto = Producto::with(['Inventario', 'Inventario_Proveedor.Preveedor'])->findOrFail($id);
            $almacenes = \App\Models\Inventario\Almacen::with('Ubicaciones')->get();

            $seriesDisponibles = \App\Models\Inventario\RegistroProducto::with(['UbicacionExacta', 'Almacen'])
                ->whereNotIn('estado', ['ENTREGADO', 'INVALIDO', 'GARANTIA', 'DEFECTUOSO', 'ABIERTO', 'ELIMINADO', 'DIVIDIDO', 'REUNIDO', 'DEVOLUCION'])
                ->whereHas('DetalleComprobante', function ($q) use ($id) {
                    $q->where('idProducto', $id);
                })
                ->get();

            $html = view('productos.partials.modal_ubicacion_body', compact('producto', 'almacenes', 'seriesDisponibles'))->render();
            $html = mb_convert_encoding($html, 'UTF-8', 'UTF-8');

            return response()->json(['html' => $html]);
        } catch (\Exception $e) {
            \Log::error('Error en obtenerUbicacionHtml: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
            return response()->json(['error' => 'Error interno del servidor.'], 500);
        }
    }



    public function updateProduct($idProducto, Request $request)
    {
        $userModel = $this->headerService->getModelUser();
        foreach ($userModel->Accesos as $acceso) {
            if ($acceso->idVista == 2) {
                $arrayProduct = array();
                $titulo = $request->input('titulo');
                if ($titulo && str_starts_with($titulo, 'B64:')) {
                    $titulo = base64_decode(substr($titulo, 4));
                }
                $marca = $request->input('marca');
                $precio = 0;
                $estado = $request->input('estado');
                $garantia = $request->input('garantia');
                $upc = $request->input('upc');
                $modelo = $request->input('modelo');
                $partnumber = $request->input('partnumber');
                $stock = $request->input('stock');
                $stockproveedor = $request->input('stockproveedor');
                $proveedor = $request->input('proveedor');

                $descripcion = $request->input('descripcion');
                if ($descripcion && str_starts_with($descripcion, 'B64:')) {
                    $descripcion = base64_decode(substr($descripcion, 4));
                }

                $tipoprecio = $request->input('tipoprecio');
                $stockminimo = $request->input('stockminimo');
                //videos
                $video1 = $request->input('videoUrl1');
                $video2 = $request->input('videoUrl2');

                try {
                    \DB::beginTransaction();
                    // Solo actualizar si el campo fue enviado (no está disabled)
                    if ($request->has('titulo')) {
                        $productoActual = Producto::with('DetalleProducto')->find(decrypt($idProducto));
                        if (
                            $productoActual
                            && $productoActual->es_padre
                            && optional($productoActual->DetalleProducto)->tipo_variante === 'CONFIGURACION'
                            && Producto::tituloContieneRamOAlmacenamiento($titulo)
                        ) {
                            \DB::rollBack();
                            $this->headerService->sendFlashAlerts(
                                'Título no válido para Padre',
                                'Un Contenedor Padre de Configuración no debe incluir datos de RAM ni Almacenamiento en el título para evitar confusiones al cliente.',
                                'warning',
                                'btn-warning'
                            );
                            return redirect()->back();
                        }
                        $arrayProduct['nombreProducto'] = $titulo;
                    }
                    if ($request->has('tipoprecio') && !empty($tipoprecio)) {
                        if ($tipoprecio == 'SOL') {
                            // Determinar el TC correcto que se estaba usando
                            $usar_tc_fijo_submit = $request->boolean('usar_tc_fijo');
                            $tc_fijo_submit = $request->input('tc_fijo');

                            if ($usar_tc_fijo_submit) {
                                $tcAUsar = $this->calculadoraService->getTasaCambio(); // SUNAT
                            } else {
                                if (!empty($tc_fijo_submit) && $tc_fijo_submit > 0) {
                                    $tcAUsar = $tc_fijo_submit; // Personalizado
                                } else {
                                    $tcAUsar = $this->calculadoraService->getTasaFija()->tasaCambio; // Global Fijo
                                }
                            }

                            $precio = $request->input('precio') / $tcAUsar;
                            $ganancia = $request->input('ganancia') / $tcAUsar;
                        } else {
                            $precio = $request->input('precio');
                            $ganancia = $request->input('ganancia');
                        }
                    } else {
                        $precio = null;
                    }

                    if ($request->has('ganancia') && !is_null($ganancia)) {
                        $arrayProduct['gananciaExtra'] = $ganancia;
                    }

                    if ($request->has('precio') && !is_null($precio)) {
                        $arrayProduct['precioDolar'] = $precio;
                    }

                    if ($request->has('garantia')) {
                        $arrayProduct['garantia'] = $garantia;
                    }

                    if ($request->has('upc')) {
                        $arrayProduct['UPC'] = $upc;
                    }

                    if ($request->has('modelo')) {
                        if (!empty($modelo) && $this->productoService->existsByModelo($modelo, decrypt($idProducto))) {
                            $this->headerService->sendFlashAlerts('Modelo existente', 'Ya se encuentra registrado con otro producto', 'info', 'btn-warning');
                            return redirect()->back();
                        }
                        $arrayProduct['modelo'] = $modelo;
                    }

                    if ($request->has('partnumber')) {
                        $arrayProduct['partNumber'] = $partnumber;
                    }

                    if ($request->has('descripcion')) {
                        $arrayProduct['descripcionProducto'] = $descripcion;
                    }

                    if ($request->has('estado')) {
                        $arrayProduct['estadoProductoWeb'] = $estado;
                    }

                    if ($request->has('marca')) {
                        $arrayProduct['idMarca'] = $marca;
                    }

                    if ($request->has('stockminimo')) {
                        $arrayProduct['stockMin'] = $stockminimo;
                    }

                    $arrayProduct['usar_tc_fijo'] = $request->boolean('usar_tc_fijo');

                    if ($request->has('tc_fijo')) {
                        $arrayProduct['tc_fijo'] = $request->input('tc_fijo');
                    }


                    if (!empty($video1)) {
                        $videoId1 = $this->productoService->getYoutubeVideoId($video1);
                        $arrayProduct['videoUrl1'] = $videoId1 ?: null;
                    }

                    if (!empty($video2)) {
                        $videoId2 = $this->productoService->getYoutubeVideoId($video2);
                        $arrayProduct['videoUrl2'] = $videoId2 ?: null;
                    }

                    foreach (['imgone', 'imgtwo', 'imgtree', 'imgfour'] as $campoImg) {
                        if ($request->hasFile($campoImg)) {
                            $fileImg = $request->file($campoImg);
                            $extImg = strtolower((string) $fileImg->getClientOriginalExtension());
                            $mimeImg = strtolower((string) $fileImg->getMimeType());
                            if (
                                $extImg === 'avif'
                                || $mimeImg === 'image/avif'
                                || !in_array($extImg, ['jpg', 'jpeg', 'png', 'webp'], true)
                                || ($mimeImg !== '' && !in_array($mimeImg, ['image/jpeg', 'image/png', 'image/webp'], true))
                            ) {
                                throw new \Exception('Formato de imagen no permitido (no se acepta .avif). Solo se permiten JPG, PNG o WEBP.');
                            }
                        }
                    }

                    $this->productoService->updateProduct(decrypt($idProducto), $arrayProduct, $request->file('imgone'), $request->file('imgtwo'), $request->file('imgtree'), $request->file('imgfour'));

                    if (!is_null($stock)) {
                        $this->productoService->updateInventory(decrypt($idProducto), $stock);
                    }

                    $ubicacion = $request->input('idUbicacionExacta');
                    if (!is_null($ubicacion)) {
                        $this->productoService->updateUbicacion(decrypt($idProducto), $ubicacion);
                    }

                    if (!is_null($proveedor) && !is_null($stockproveedor)) {
                        $arraySeguimiento = array();
                        $arraySeguimiento['idProveedor'] = $proveedor;
                        $arraySeguimiento['stock'] = $stockproveedor;

                        $this->productoService->updateSeguimiento(decrypt($idProducto), $arraySeguimiento);
                    }

                    $this->productoService->validateState(decrypt($idProducto));

                    // -- Precio de Tienda --
                    if ($request->has('precioTienda')) {
                        $nuevoPrecio = floatval($request->input('precioTienda'));
                        $realId = decrypt($idProducto);
                        $precioActual = \App\Models\Precios\PrecioTienda::where('idProducto', $realId)->first();

                        if ($precioActual) {
                            $precioAnterior = $precioActual->precioTienda;
                            if (abs($precioAnterior - $nuevoPrecio) > 0.001) {
                                // Registrar historial
                                \App\Models\Precios\HistorialPrecioTienda::create([
                                    'idProducto'     => $realId,
                                    'precioAnterior'  => $precioAnterior,
                                    'precioNuevo'     => $nuevoPrecio,
                                    'idUser'          => $userModel->idUser,
                                ]);
                                $precioActual->update([
                                    'precioTienda' => $nuevoPrecio,
                                    'updated_at'   => now(),
                                ]);
                            }
                        } else {
                            \App\Models\Precios\PrecioTienda::create([
                                'idProducto'   => $realId,
                                'precioTienda' => $nuevoPrecio,
                                'updated_at'   => now(),
                            ]);
                            // Primer registro: historial 0 -> nuevo
                            if ($nuevoPrecio > 0) {
                                \App\Models\Precios\HistorialPrecioTienda::create([
                                    'idProducto'     => $realId,
                                    'precioAnterior'  => 0,
                                    'precioNuevo'     => $nuevoPrecio,
                                    'idUser'          => $userModel->idUser,
                                ]);
                            }
                        }
                    }

                    if ($request->has('mostrarPrecioWeb') || $request->has('precio_pase') || $request->has('solo_venta_online') || $request->has('plazo_entrega_online') || $request->has('teclado_ingles')) {
                        $realId = decrypt($idProducto);
                        $mostrarWeb = $request->input('mostrarPrecioWeb') == '1' ? true : false;
                        $precioPase = $request->input('precio_pase') ? floatval($request->input('precio_pase')) : null;
                        $soloVentaOnline = $request->input('solo_venta_online') == '1' ? true : false;
                        $plazoEntregaOnline = trim((string) $request->input('plazo_entrega_online', ''));
                        $plazoEntregaOnline = $plazoEntregaOnline !== '' ? mb_substr($plazoEntregaOnline, 0, 80) : null;
                        $tecladoIngles = $request->input('teclado_ingles') == '1' ? true : false;

                        $datosDetalle = [
                            'mostrarPrecioWeb' => $mostrarWeb,
                            'precio_pase' => $precioPase,
                            'solo_venta_online' => $soloVentaOnline,
                            'plazo_entrega_online' => $soloVentaOnline ? $plazoEntregaOnline : null,
                        ];
                        if ($request->has('teclado_ingles')) {
                            $datosDetalle['teclado_ingles'] = $tecladoIngles;
                        }

                        \App\Models\Catalogo\DetalleProducto::updateOrCreate(
                            ['idProducto' => $realId],
                            $datosDetalle
                        );
                    }

                    \DB::commit();
                    $this->headerService->sendFlashAlerts('Producto actualizado', 'Los datos e imagenes se actualizaron correctamente.', 'success', 'btn-success');
                    return redirect()->back();
                } catch (\Exception $e) {
                    \DB::rollBack();
                    \Log::error('Error en updateProduct: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
                    $this->headerService->sendFlashAlerts('Error en la operacion', 'Hubo un error al actualizar el producto: ' . $e->getMessage(), 'error', 'btn-danger');
                    return redirect()->back();
                }
            }
        }
        $this->headerService->sendFlashAlerts('Acceso denegado', 'No tienes permiso para ingresar a esta pestaña', 'warning', 'btn-danger');
        return redirect()->route('dashboard', ['user' => $userModel]);
    }

    public function insertOrUpdateDetails(Request $request)
    {
        $userModel = $this->headerService->getModelUser();
        foreach ($userModel->Accesos as $acceso) {
            if ($acceso->idVista == 2) {
                $idProducto = $request->input('idproducto');
                $updateCaracteristicas = $request->input('updatecaracteristicas', []);
                $insertCaracteristicas = $request->input('insertcaracteristicas', []);
                $proba = false;
                try {
                    $this->productoService->insertOrUpdateCaracteristicas($idProducto, $insertCaracteristicas, $updateCaracteristicas);
                    $proba = true;
                } catch (Exception $e) {
                    $proba = false;
                }

                if (!$proba) {
                    $this->headerService->sendFlashAlerts('Error en la operacion', 'Hubo un error en la transaccion', 'error', 'btn-danger');
                }

                return redirect()->back();
            }
        }
        $this->headerService->sendFlashAlerts('Acceso denegado', 'No tienes permiso para ingresar a esta pestaña', 'warning', 'btn-danger');
        return redirect()->route('dashboard', ['user' => $userModel]);
    }

    public function deleteDetail($idProducto, Request $request)
    {
        $idCaracteristica = $request->input('idcaracteristica');
        $userModel = $this->headerService->getModelUser();
        foreach ($userModel->Accesos as $acceso) {
            if ($acceso->idVista == 2) {
                if (isset($idCaracteristica)) {
                    $this->productoService->deleteCaracteristicaXProduct(decrypt($idProducto), $idCaracteristica);
                    return back();
                }
            }
        }
        $this->headerService->sendFlashAlerts('Acceso denegado', 'No tienes permiso para ingresar a esta pestaña', 'warning', 'btn-danger');
        return redirect()->route('dashboard', ['user' => $userModel]);
    }



    public function quickCreateGrupo(Request $request)
    {
        $userModel = $this->headerService->getModelUser();
        foreach ($userModel->Accesos as $acceso) {
            if ($acceso->idVista == 2 || $acceso->idVista == 7) {
                $categoria = $request->input('categoria');
                $grupo = $request->input('grupo');
                $img = $request->file('img');
                $tipo = $request->input('tipo');

                if (empty($categoria) || empty($grupo) || empty($tipo) || empty($img)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Todos los campos son obligatorios, incluyendo la imagen.'
                    ], 400);
                }

                try {
                    $configService = app(\App\Services\ConfiguracionServiceInterface::class);
                    $configService->createGrupoProducto($categoria, $grupo, $tipo, $img);

                    $newGrupo = GrupoProducto::orderBy('idGrupoProducto', 'desc')->first();

                    if ($newGrupo) {
                        return response()->json([
                            'success' => true,
                            'message' => 'Grupo creado correctamente.',
                            'grupo' => [
                                'idGrupoProducto' => $newGrupo->idGrupoProducto,
                                'nombreGrupo' => $newGrupo->nombreGrupo,
                                'idCategoria' => $newGrupo->idCategoria,
                                'nombreCategoria' => optional($newGrupo->CategoriaProducto)->nombreCategoria ?? ''
                            ]
                        ]);
                    }

                    return response()->json([
                        'success' => false,
                        'message' => 'No se pudo obtener el grupo recién creado.'
                    ], 500);
                } catch (Exception $e) {
                    \Log::error('Error in quickCreateGrupo: ' . $e->getMessage());
                    return response()->json([
                        'success' => false,
                        'message' => 'Error al crear el grupo: ' . $e->getMessage()
                    ], 500);
                }
            }
        }

        return response()->json([
            'success' => false,
            'message' => 'Acceso denegado.'
        ], 403);
    }

    public function crearProductoPadre(Request $request)
    {
        $userModel = $this->headerService->getModelUser();
        $request->validate([
            'nombreProducto' => 'required|string|max:255',
            'modelo' => 'required|string|max:100',
            'idMarca' => 'required|integer',
            'idGrupo' => 'required|integer',
        ]);

        $tipoVariante = $this->normalizarTipoVariante($request->input('tipo_variante'));
        if ($tipoVariante === 'CONFIGURACION' && !in_array((int) $request->input('idGrupo'), Producto::GRUPOS_CONFIGURABLES_RAM_SSD, true)) {
            $this->headerService->sendFlashAlerts(
                'Grupo no compatible',
                'Las variantes de RAM y Almacenamiento solo aplican a Laptops, PCs, All in One y Mini PC.',
                'warning',
                'btn-warning'
            );
            return back();
        }

        $grupo = GrupoProducto::with('CategoriaProducto')->findOrFail($request->input('idGrupo'));
        $deltronService = app()->make(\App\Services\Deltron\DeltronApiService::class);
        $codigoPadre = $deltronService->generarSiguienteCodigoProducto(
            $grupo->idGrupoProducto,
            $grupo->nombreGrupo,
            $grupo->CategoriaProducto ? $grupo->CategoriaProducto->nombreCategoria : null
        );

        $lastId = (int) Producto::max('idProducto');
        $idNuevoPadre = $lastId + 1;

        $idActual = $request->input('idProductoActual');
        $productoOrigen = $idActual ? Producto::with('Caracteristicas_Producto')->find($idActual) : null;

        $imgPadre1 = $productoOrigen?->imagenProducto1 ?: $request->input('imagenProducto1');
        if (empty($imgPadre1) || str_contains($imgPadre1, 'noimagen.webp')) {
            $imgPadre1 = 'noimagen.webp';
        }

        $descripcionInput = trim((string) $request->input('descripcionProducto', ''));
        $descripcionPadre = $descripcionInput !== ''
            ? $descripcionInput
            : ($productoOrigen?->descripcionProducto ?? '');

        $nombrePadre = trim((string) $request->input('nombreProducto'));
        if ($tipoVariante === 'CONFIGURACION') {
            $nombrePadre = Producto::limpiarTituloConfiguracion($nombrePadre);
        }

        $padre = new Producto();
        $padre->idProducto = $idNuevoPadre;
        $padre->idMarca = $request->input('idMarca');
        $padre->idGrupo = $request->input('idGrupo');
        $padre->codigoProducto = $codigoPadre;
        $padre->UPC = '0';
        $padre->nombreProducto = $nombrePadre;
        $padre->modelo = trim($request->input('modelo'));
        $padre->partNumber = trim($request->input('partNumber') ?: $request->input('modelo'));
        $padre->precioDolar = floatval($request->input('precioDolar', 0));
        $padre->gananciaExtra = 0.00;
        $padre->garantia = $request->input('garantia', '12 meses');
        $padre->descripcionProducto = $descripcionPadre;
        $padre->imagenProducto1 = $imgPadre1;
        $padre->imagenProducto2 = $productoOrigen?->imagenProducto2;
        $padre->imagenProducto3 = $productoOrigen?->imagenProducto3;
        $padre->imagenProducto4 = $productoOrigen?->imagenProducto4;
        $padre->videoUrl1 = $productoOrigen?->videoUrl1;
        $padre->videoUrl2 = $productoOrigen?->videoUrl2;
        $padre->estadoProductoWeb = 'DISPONIBLE';
        $padre->stockMin = 1;
        $padre->usar_tc_fijo = 1;
        $padre->es_padre = 1;
        $padre->idProductoPadre = null;
        $padre->save();

        if ($productoOrigen) {
            foreach ($productoOrigen->Caracteristicas_Producto as $caracOrigen) {
                if ($tipoVariante === 'CONFIGURACION' && in_array((int) $caracOrigen->idCaracteristica, [5, 6], true)) {
                    continue;
                }
                DB::table('Caracteristicas_Producto')->updateOrInsert(
                    ['idCaracteristica' => $caracOrigen->idCaracteristica, 'idProducto' => $padre->idProducto],
                    ['caracteristicaProducto' => $caracOrigen->caracteristicaProducto]
                );
            }
        }

        \App\Models\Catalogo\DetalleProducto::updateOrCreate(
            ['idProducto' => $padre->idProducto],
            [
                'mostrarPrecioWeb' => true,
                'tipo_variante' => $tipoVariante,
                'valor_variante' => '',
                'codigo_color_hex' => $tipoVariante === 'COLOR' ? '' : null,
            ]
        );

        // Si se selecciono vincular el producto actual donde se abrio el modal:
        if ($request->boolean('vincular_actual') && $productoOrigen) {
            $hijo = $productoOrigen;
            if ($hijo && $hijo->idProducto != $padre->idProducto) {
                $hijo->idProductoPadre = $padre->idProducto;
                $hijo->es_padre = 0;
                $hijo->save();

                if ($tipoVariante === 'CONFIGURACION') {
                    $specs = $hijo->Caracteristicas_Producto->keyBy('idCaracteristica');
                    $ramActual = trim((string) ($request->input('variante_ram_actual') ?: ($specs->get(5)?->caracteristicaProducto ?? '')));
                    $almActual = trim((string) ($request->input('variante_almacenamiento_actual') ?: ($specs->get(6)?->caracteristicaProducto ?? '')));
                    $valorVariante = $this->formatearValorConfiguracion($ramActual, $almActual);

                    DetalleProducto::updateOrCreate(
                        ['idProducto' => $hijo->idProducto],
                        [
                            'tipo_variante' => 'CONFIGURACION',
                            'valor_variante' => $valorVariante,
                            'codigo_color_hex' => null,
                            'mostrarPrecioWeb' => true,
                        ]
                    );

                    if ($ramActual !== '' && $almActual !== '') {
                        ProductoVarianteConfig::updateOrCreate(
                            ['idProducto' => $hijo->idProducto],
                            ['ram' => $ramActual, 'almacenamiento' => $almActual]
                        );
                    }

                    $this->sincronizarCaracteristicasConfiguracion($hijo->idProducto, $ramActual, $almActual);
                } else {
                    $colorNombre = trim($request->input('color_actual', ''));
                    $colorHex = trim($request->input('color_hex_actual', '#6c757d'));

                    DetalleProducto::updateOrCreate(
                        ['idProducto' => $hijo->idProducto],
                        [
                            'tipo_variante' => 'COLOR',
                            'valor_variante' => $colorNombre ?: 'Variante',
                            'codigo_color_hex' => $colorHex ?: '#6c757d',
                            'mostrarPrecioWeb' => true,
                        ]
                    );

                    ProductoVarianteConfig::where('idProducto', $hijo->idProducto)->delete();
                }
            }
        }

        $this->headerService->sendFlashAlerts(
            'Producto Padre Creado',
            "Se creo el contenedor padre {$padre->nombreProducto} ({$padre->modelo}) exitosamente.",
            'success',
            'btn-success'
        );

        return redirect()->route('producto', [encrypt($padre->idProducto)]);
    }

    private function resolverIdProducto($id)
    {
        if (empty($id)) {
            return null;
        }

        if (is_numeric($id)) {
            return (int) $id;
        }

        try {
            $decrypted = decrypt($id);
            return is_numeric($decrypted) ? (int) $decrypted : $decrypted;
        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            return is_numeric($id) ? (int) $id : $id;
        } catch (\Exception $e) {
            return is_numeric($id) ? (int) $id : $id;
        }
    }

    public function convertirEnPadre(Request $request, $idProducto)
    {
        $id = $this->resolverIdProducto($idProducto);
        $producto = Producto::findOrFail($id);
        $tipoVariante = $this->normalizarTipoVariante($request->input('tipo_variante'));

        if ($tipoVariante === 'CONFIGURACION' && !$producto->esConfigurableRamSsd()) {
            $this->headerService->sendFlashAlerts(
                'Grupo no compatible',
                'Las variantes de RAM y Almacenamiento solo aplican a Laptops, PCs, All in One y Mini PC.',
                'warning',
                'btn-warning'
            );
            return back();
        }

        $producto->es_padre = 1;
        $producto->idProductoPadre = null;
        if ($tipoVariante === 'CONFIGURACION') {
            $producto->nombreProducto = Producto::limpiarTituloConfiguracion($producto->nombreProducto);
            DB::table('Caracteristicas_Producto')
                ->where('idProducto', $producto->idProducto)
                ->whereIn('idCaracteristica', [5, 6])
                ->delete();
            ProductoVarianteConfig::where('idProducto', $producto->idProducto)->delete();
        }
        $producto->save();

        DetalleProducto::updateOrCreate(
            ['idProducto' => $producto->idProducto],
            [
                'mostrarPrecioWeb' => true,
                'tipo_variante' => $tipoVariante,
                'valor_variante' => '',
                'codigo_color_hex' => $tipoVariante === 'COLOR' ? '' : null,
            ]
        );

        $this->headerService->sendFlashAlerts(
            'Convertido a Padre',
            "El producto {$producto->modelo} ahora es un Contenedor Padre de variantes.",
            'success',
            'btn-success'
        );

        return back();
    }

    public function vincularVariante(Request $request, $idPadre)
    {
        $userModel = $this->headerService->getModelUser();
        $idPadre = $this->resolverIdProducto($idPadre);
        $idHijo = $this->resolverIdProducto($request->input('idProductoHijo'));

        if (!$idPadre || !$idHijo) {
            $this->headerService->sendFlashAlerts('Error', 'No se especifico el producto padre o hijo.', 'warning', 'btn-danger');
            return back();
        }

        $padre = Producto::with(['DetalleProducto', 'variantes.VarianteConfig', 'variantes.DetalleProducto'])->findOrFail($idPadre);
        $hijo = Producto::findOrFail($idHijo);

        if ($hijo->idProducto == $padre->idProducto) {
            $this->headerService->sendFlashAlerts('Error', 'Un producto no puede ser variante de si mismo', 'warning', 'btn-danger');
            return back();
        }

        if ($padre->idProductoPadre) {
            $this->headerService->sendFlashAlerts('Error', 'El producto seleccionado como padre ya es una variante de otro producto', 'warning', 'btn-danger');
            return back();
        }

        if ($hijo->es_padre && $hijo->variantes()->exists()) {
            $this->headerService->sendFlashAlerts('Error', 'El producto hijo ya tiene variantes asociadas. Desvincula sus variantes primero.', 'warning', 'btn-danger');
            return back();
        }

        if ((int) $hijo->idGrupo !== (int) $padre->idGrupo) {
            $this->headerService->sendFlashAlerts(
                'Grupo incompatible',
                'Solo se pueden vincular productos hijos que pertenezcan al mismo grupo que el producto padre.',
                'warning',
                'btn-warning'
            );
            return back();
        }

        $tipoVariantePadre = $this->normalizarTipoVariante(
            optional($padre->DetalleProducto)->tipo_variante ?: $request->input('tipo_variante')
        );

        if ($tipoVariantePadre === 'CONFIGURACION') {
            if (!$padre->esConfigurableRamSsd() || !$hijo->esConfigurableRamSsd()) {
                $this->headerService->sendFlashAlerts(
                    'Producto no compatible',
                    'Solo se pueden vincular variantes RAM/Almacenamiento entre Laptops, PCs, All in One y Mini PC.',
                    'warning',
                    'btn-warning'
                );
                return back();
            }

            $ram = trim((string) $request->input('variante_ram', ''));
            $alm = trim((string) $request->input('variante_almacenamiento', ''));

            if ($ram === '' || $alm === '') {
                $this->headerService->sendFlashAlerts(
                    'Datos incompletos',
                    'Debes especificar la Memoria RAM y el Almacenamiento para vincular esta variante.',
                    'warning',
                    'btn-warning'
                );
                return back();
            }

            if ($this->existeConfiguracionDuplicada($padre, $ram, $alm, (int) $hijo->idProducto)) {
                $this->headerService->sendFlashAlerts(
                    'Configuración duplicada',
                    "Ya existe una variante con la configuración {$ram} / {$alm} vinculada a {$padre->modelo}.",
                    'warning',
                    'btn-warning'
                );
                return back();
            }

            $hijo->idProductoPadre = $padre->idProducto;
            $hijo->es_padre = 0;
            $hijo->save();

            $padre->es_padre = 1;
            $padre->save();

            DetalleProducto::firstOrCreate(
                ['idProducto' => $padre->idProducto],
                [
                    'tipo_variante' => 'CONFIGURACION',
                    'valor_variante' => '',
                    'codigo_color_hex' => null,
                    'mostrarPrecioWeb' => true,
                ]
            );

            DetalleProducto::updateOrCreate(
                ['idProducto' => $hijo->idProducto],
                [
                    'tipo_variante' => 'CONFIGURACION',
                    'valor_variante' => $this->formatearValorConfiguracion($ram, $alm),
                    'codigo_color_hex' => null,
                    'mostrarPrecioWeb' => true,
                ]
            );

            ProductoVarianteConfig::updateOrCreate(
                ['idProducto' => $hijo->idProducto],
                [
                    'ram' => $ram,
                    'almacenamiento' => $alm,
                ]
            );

            $this->sincronizarCaracteristicasConfiguracion($hijo->idProducto, $ram, $alm);
        } else {
            $color = trim($request->input('color', ''));
            $colorHex = trim($request->input('color_hex', '#6c757d'));

            $hijo->idProductoPadre = $padre->idProducto;
            $hijo->es_padre = 0;
            $hijo->save();

            $padre->es_padre = 1;
            $padre->save();

            // Asegurar DetalleProducto para el padre si no existe
            DetalleProducto::firstOrCreate(
                ['idProducto' => $padre->idProducto],
                [
                    'tipo_variante' => 'COLOR',
                    'valor_variante' => '',
                    'codigo_color_hex' => '',
                    'mostrarPrecioWeb' => true
                ]
            );

            DetalleProducto::updateOrCreate(
                ['idProducto' => $hijo->idProducto],
                [
                    'tipo_variante' => 'COLOR',
                    'valor_variante' => $color ?: 'Variante',
                    'codigo_color_hex' => $colorHex ?: '#6c757d',
                    'mostrarPrecioWeb' => true
                ]
            );

            ProductoVarianteConfig::where('idProducto', $hijo->idProducto)->delete();
        }

        $this->headerService->sendFlashAlerts('Variante Vinculada', "Se vinculo {$hijo->modelo} al producto padre {$padre->modelo}", 'success', 'btn-success');
        return back();
    }

    public function crearVarianteConfiguracion(Request $request, $idPadre)
    {
        $idPadreResolved = $this->resolverIdProducto($idPadre);
        $padre = Producto::with(['DetalleProducto', 'variantes.VarianteConfig', 'variantes.DetalleProducto', 'GrupoProducto.CategoriaProducto'])
            ->findOrFail($idPadreResolved);

        $tipoVariantePadre = $this->normalizarTipoVariante(optional($padre->DetalleProducto)->tipo_variante);
        if (!$padre->es_padre || $tipoVariantePadre !== 'CONFIGURACION' || !$padre->esConfigurableRamSsd()) {
            $this->headerService->sendFlashAlerts(
                'Acción no permitida',
                'Solo los Contenedores Padre de Laptops, PCs, All in One y Mini PC de tipo Configuración permiten clonar variantes desde aquí.',
                'warning',
                'btn-warning'
            );
            return back();
        }

        $request->validate([
            'variante_ram' => 'required|string|max:40',
            'variante_almacenamiento' => 'required|string|max:40',
            'precioDolar' => 'required|numeric|min:0',
            'nombreProducto' => 'nullable|string|max:255',
            'modelo' => 'nullable|string|max:100',
            'partNumber' => 'nullable|string|max:100',
            'idProductoBase' => 'nullable|integer',
        ]);

        $ram = trim((string) $request->input('variante_ram'));
        $alm = trim((string) $request->input('variante_almacenamiento'));

        if ($this->existeConfiguracionDuplicada($padre, $ram, $alm)) {
            $this->headerService->sendFlashAlerts(
                'Configuración duplicada',
                "Ya existe una variante con la configuración {$ram} / {$alm} en {$padre->modelo}.",
                'warning',
                'btn-warning'
            );
            return back();
        }

        $idProductoBase = $request->input('idProductoBase');
        $base = null;
        if ($idProductoBase) {
            $candidato = Producto::find($idProductoBase);
            if ($candidato && ($candidato->idProducto == $padre->idProducto || $candidato->idProductoPadre == $padre->idProducto)) {
                $base = $candidato;
            }
        }
        if (!$base) {
            $base = $padre->variantes->first() ?: $padre;
        }

        $modeloManual = trim((string) $request->input('modelo', ''));
        if ($modeloManual !== '' && Producto::where('modelo', $modeloManual)->exists()) {
            $this->headerService->sendFlashAlerts(
                'Modelo ya existente',
                "El modelo {$modeloManual} ya se encuentra registrado en otro producto.",
                'warning',
                'btn-warning'
            );
            return back();
        }

        $partNumberManual = trim((string) $request->input('partNumber', ''));
        if ($partNumberManual !== '' && $partNumberManual !== '0' && Producto::where('partNumber', $partNumberManual)->exists()) {
            $this->headerService->sendFlashAlerts(
                'Part Number ya existente',
                "El Part Number {$partNumberManual} ya se encuentra registrado en otro producto.",
                'warning',
                'btn-warning'
            );
            return back();
        }

        $nuevoHijo = DB::transaction(function () use ($request, $padre, $base, $ram, $alm, $modeloManual, $partNumberManual) {
            $grupo = $base->GrupoProducto ?: GrupoProducto::with('CategoriaProducto')->findOrFail($base->idGrupo);
            $deltronService = app()->make(\App\Services\Deltron\DeltronApiService::class);
            $codigoProducto = $deltronService->generarSiguienteCodigoProducto(
                $grupo->idGrupoProducto,
                $grupo->nombreGrupo,
                $grupo->CategoriaProducto ? $grupo->CategoriaProducto->nombreCategoria : null
            );

            $idNuevo = ((int) Producto::max('idProducto')) + 1;
            $modeloFinal = $modeloManual !== ''
                ? $modeloManual
                : $this->generarModeloUnicoConfiguracion($base->modelo ?: $padre->modelo, $ram, $alm);

            $partNumberBase = trim((string) ($base->partNumber ?: ($padre->partNumber ?: $modeloFinal)));
            if ($partNumberBase === '' || $partNumberBase === '0') {
                $partNumberBase = $modeloFinal;
            }
            $partNumberFinal = $partNumberManual !== ''
                ? $partNumberManual
                : $this->generarPartNumberUnicoConfiguracion($partNumberBase, $ram, $alm);

            $nombreManual = trim((string) $request->input('nombreProducto', ''));
            $tituloBasePadre = Producto::limpiarTituloConfiguracion($padre->nombreProducto);
            $nombreFinal = $nombreManual !== ''
                ? mb_substr($nombreManual, 0, 255)
                : mb_substr($tituloBasePadre . " ({$ram} RAM / {$alm})", 0, 255);

            $fuentesMedia = collect([$base])->merge($padre->variantes)->push($padre)->unique('idProducto');
            $primerValorNoVacio = static function (string $campo) use ($fuentesMedia) {
                foreach ($fuentesMedia as $fuente) {
                    $val = $fuente->{$campo} ?? null;
                    if (!empty($val) && !($campo === 'imagenProducto1' && str_contains((string) $val, 'noimagen.webp'))) {
                        return $val;
                    }
                }
                return null;
            };

            $hijo = new Producto();
            $hijo->idProducto = $idNuevo;
            $hijo->idMarca = $base->idMarca;
            $hijo->idGrupo = $base->idGrupo;
            $hijo->codigoProducto = $codigoProducto;
            $hijo->UPC = '0';
            $hijo->nombreProducto = $nombreFinal;
            $hijo->modelo = $modeloFinal;
            $hijo->partNumber = $partNumberFinal;
            $hijo->precioDolar = round((float) $request->input('precioDolar'), 2);
            $hijo->gananciaExtra = (float) ($base->gananciaExtra ?? 0.00);
            $hijo->garantia = $base->garantia ?: '12 meses';
            $hijo->descripcionProducto = $primerValorNoVacio('descripcionProducto') ?? '';
            $hijo->imagenProducto1 = $primerValorNoVacio('imagenProducto1') ?: 'noimagen.webp';
            $hijo->imagenProducto2 = $primerValorNoVacio('imagenProducto2');
            $hijo->imagenProducto3 = $primerValorNoVacio('imagenProducto3');
            $hijo->imagenProducto4 = $primerValorNoVacio('imagenProducto4');
            $hijo->videoUrl1 = $primerValorNoVacio('videoUrl1');
            $hijo->videoUrl2 = $primerValorNoVacio('videoUrl2');
            $hijo->estadoProductoWeb = 'DISPONIBLE';
            $hijo->stockMin = (int) ($base->stockMin ?: 1);
            $hijo->usar_tc_fijo = $base->usar_tc_fijo !== null ? (bool) $base->usar_tc_fijo : true;
            $hijo->tc_fijo = $base->tc_fijo;
            $hijo->es_padre = 0;
            $hijo->idProductoPadre = $padre->idProducto;
            $hijo->save();

            DetalleProducto::updateOrCreate(
                ['idProducto' => $hijo->idProducto],
                [
                    'mostrarPrecioWeb' => true,
                    'solo_venta_online' => false,
                    'plazo_entrega_online' => null,
                    'teclado_ingles' => (bool) (optional($base->DetalleProducto)->teclado_ingles ?? false),
                    'tipo_variante' => 'CONFIGURACION',
                    'valor_variante' => $this->formatearValorConfiguracion($ram, $alm),
                    'codigo_color_hex' => null,
                ]
            );

            ProductoVarianteConfig::updateOrCreate(
                ['idProducto' => $hijo->idProducto],
                [
                    'ram' => $ram,
                    'almacenamiento' => $alm,
                ]
            );

            $almacenes = Almacen::all();
            foreach ($almacenes as $almacen) {
                Inventario::firstOrCreate(
                    ['idProducto' => $hijo->idProducto, 'idAlmacen' => $almacen->idAlmacen],
                    ['stock' => 0]
                );
            }

            $caracteristicasBase = DB::table('Caracteristicas_Producto')
                ->where('idProducto', $base->idProducto)
                ->get();

            if ($caracteristicasBase->isEmpty()) {
                foreach ($fuentesMedia as $fuente) {
                    if ((int) $fuente->idProducto === (int) $base->idProducto) {
                        continue;
                    }
                    $candidatoSpecs = DB::table('Caracteristicas_Producto')
                        ->where('idProducto', $fuente->idProducto)
                        ->get();
                    if ($candidatoSpecs->isNotEmpty()) {
                        $caracteristicasBase = $candidatoSpecs;
                        break;
                    }
                }
            }

            foreach ($caracteristicasBase as $carac) {
                DB::table('Caracteristicas_Producto')->updateOrInsert(
                    ['idCaracteristica' => $carac->idCaracteristica, 'idProducto' => $hijo->idProducto],
                    ['caracteristicaProducto' => $carac->caracteristicaProducto]
                );
            }

            $this->sincronizarCaracteristicasConfiguracion($hijo->idProducto, $ram, $alm);

            return $hijo;
        });

        $this->headerService->sendFlashAlerts(
            'Configuración Creada',
            "Se creó la variante {$nuevoHijo->modelo} ({$ram} / {$alm}) vinculada a {$padre->modelo}.",
            'success',
            'btn-success'
        );

        return back();
    }

    private function normalizarTipoVariante(?string $tipo): string
    {
        return strtoupper(trim((string) $tipo)) === 'CONFIGURACION' ? 'CONFIGURACION' : 'COLOR';
    }

    private function formatearValorConfiguracion(?string $ram, ?string $almacenamiento): string
    {
        $partes = array_values(array_filter([
            trim((string) $ram),
            trim((string) $almacenamiento),
        ], fn($v) => $v !== ''));

        return !empty($partes) ? implode(' / ', $partes) : 'Configuración';
    }

    private function sincronizarCaracteristicasConfiguracion(int $idProducto, ?string $ram, ?string $almacenamiento): void
    {
        $ramLimpia = trim((string) $ram);
        $almLimpio = trim((string) $almacenamiento);

        if ($ramLimpia !== '') {
            DB::table('Caracteristicas_Producto')->updateOrInsert(
                ['idCaracteristica' => 5, 'idProducto' => $idProducto],
                ['caracteristicaProducto' => $ramLimpia]
            );
        }

        if ($almLimpio !== '') {
            DB::table('Caracteristicas_Producto')->updateOrInsert(
                ['idCaracteristica' => 6, 'idProducto' => $idProducto],
                ['caracteristicaProducto' => $almLimpio]
            );
        }
    }

    private function existeConfiguracionDuplicada(Producto $padre, string $ram, string $almacenamiento, ?int $ignorarIdProducto = null): bool
    {
        $normalizar = fn(string $texto) => mb_strtolower(preg_replace('/\s+/', ' ', trim($texto)));
        $ramBuscada = $normalizar($ram);
        $almBuscado = $normalizar($almacenamiento);

        $variantes = $padre->variantes()->with(['VarianteConfig', 'DetalleProducto'])->get();
        foreach ($variantes as $variante) {
            if ($ignorarIdProducto && (int) $variante->idProducto === $ignorarIdProducto) {
                continue;
            }
            $config = $variante->VarianteConfig;
            if ($config) {
                if ($normalizar((string) $config->ram) === $ramBuscada && $normalizar((string) $config->almacenamiento) === $almBuscado) {
                    return true;
                }
                continue;
            }
            $det = $variante->DetalleProducto;
            if ($det && $det->valor_variante && $normalizar((string) $det->valor_variante) === $normalizar("{$ram} / {$alm}")) {
                return true;
            }
        }

        return false;
    }

    private function generarModeloUnicoConfiguracion(string $modeloBase, string $ram, string $almacenamiento): string
    {
        return $this->construirIdentificadorUnicoConfiguracion('modelo', $modeloBase, $ram, $almacenamiento, 'LAPTOP');
    }

    private function generarPartNumberUnicoConfiguracion(string $partNumberBase, string $ram, string $almacenamiento): string
    {
        return $this->construirIdentificadorUnicoConfiguracion('partNumber', $partNumberBase, $ram, $almacenamiento, 'PN');
    }

    private function construirIdentificadorUnicoConfiguracion(
        string $columna,
        string $baseValor,
        string $ram,
        string $almacenamiento,
        string $fallbackPrefijo = 'LAPTOP'
    ): string {
        $prefijoLimpio = preg_replace('/-\d+GB-\d+(?:GB|TB)(?:SSD)?(?:-\d+)?$/i', '', trim($baseValor));
        $prefijo = ($prefijoLimpio !== null && $prefijoLimpio !== '') ? $prefijoLimpio : $fallbackPrefijo;

        $sufijoRam = preg_replace('/[^A-Z0-9]/', '', strtoupper($ram));
        $almSinSsd = preg_replace('/\s*SSD\b/i', '', $almacenamiento);
        $sufijoAlm = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $almSinSsd));
        $candidatoBase = mb_substr("{$prefijo}-{$sufijoRam}-{$sufijoAlm}", 0, 95);

        $candidato = $candidatoBase;
        $contador = 2;
        while (Producto::where($columna, $candidato)->exists()) {
            $candidato = mb_substr($candidatoBase, 0, 95) . '-' . $contador;
            $contador++;
        }

        return $candidato;
    }

    public function desvincularVariante(Request $request, $idHijo)
    {
        $idHijo = $this->resolverIdProducto($idHijo);
        $hijo = Producto::findOrFail($idHijo);
        $idPadreAnterior = $hijo->idProductoPadre;

        $hijo->idProductoPadre = null;
        $hijo->save();

        ProductoVarianteConfig::where('idProducto', $hijo->idProducto)->delete();

        if ($idPadreAnterior) {
            $tieneMasHijos = Producto::where('idProductoPadre', $idPadreAnterior)->exists();
            if (!$tieneMasHijos) {
                Producto::where('idProducto', $idPadreAnterior)->update(['es_padre' => 0]);
            }
        }

        $this->headerService->sendFlashAlerts('Variante Desvinculada', "El producto {$hijo->modelo} ahora es un producto individual independiente.", 'success', 'btn-success');
        return back();
    }
}
