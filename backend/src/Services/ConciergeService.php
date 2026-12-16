<?php
/**
 * Interpreta mensajes de compra, mantiene el contexto de búsqueda y consulta el catálogo.
 * La API central lo invoca para responder preguntas del conserje y proponer productos.
 */

namespace LuxorCollection\Services;

use InvalidArgumentException;
use LuxorCollection\Database;

class ConciergeService
{
    private const CATEGORIAS = [
        'anillo' => [
            'etiqueta' => 'anillos',
            'palabras' => ['anillo', 'anillos', 'argolla', 'argollas', 'sortija', 'sortijas'],
        ],
        'cadena' => [
            'etiqueta' => 'cadenas y collares',
            'palabras' => ['cadena', 'cadenas', 'gargantilla', 'collar', 'collares', 'colgante'],
        ],
        'reloj' => ['etiqueta' => 'relojes', 'palabras' => ['reloj', 'relojes']],
        'perfume' => [
            'etiqueta' => 'perfumes',
            'palabras' => ['perfume', 'perfumes', 'colonia', 'fragancia', 'fragancias'],
        ],
        'pulsera' => ['etiqueta' => 'pulseras', 'palabras' => ['pulsera', 'pulseras']],
        'aretes' => [
            'etiqueta' => 'aretes',
            'palabras' => ['arete', 'aretes', 'pendiente', 'pendientes', 'candonga'],
        ],
        'dije' => ['etiqueta' => 'dijes', 'palabras' => ['dije', 'dijes']],
    ];

    private const MONTO = '(?:\$\s*)?(\d+(?:[.,]\d{3})*(?:[.,]\d{1,2})?)\s*(millones?|millon|mil|k|m)?';
    private const LIMITE_INFERIOR = '(?:mas\s+de|mas\s+caro(?:s)?(?:\s+que)?|mayor(?:es)?\s+(?:a|que)|superior(?:es)?\s+a|por\s+encima\s+de|desde|a\s+partir\s+de|minimo(?:\s+de)?)';
    private const LIMITE_SUPERIOR = '(?:menos\s+de|mas\s+barato(?:s)?(?:\s+que)?|menor(?:es)?\s+(?:a|que)|inferior(?:es)?\s+a|por\s+debajo\s+de|hasta|maximo(?:\s+de)?|no\s+mas\s+de)';

    /** Receives the database adapter used to search the live product catalog. */
    public function __construct(private Database $db)
    {
    }

    /**
     * Handles a customer message as a catalog search or a supported FAQ response.
     * Called by POST conserje/consultar; returns UI-ready text and server-selected products.
     *
     * @param string $mensaje Current customer question or follow-up.
     * @param array|null $anterior Prior search context supplied by the conversation.
     * @return array Response type, message, suggestions/context and matching products.
     */
    public function consultar(string $mensaje, ?array $anterior = null): array
    {
        $texto = self::normalizarTexto(trim($mensaje));
        if ($texto === '') {
            throw new InvalidArgumentException('Escribe una pregunta para el conserje.');
        }

        $solicitud = self::interpretarSolicitud($mensaje, $anterior);
        if ($solicitud !== null) {
            if ($solicitud['rangoInvalido']) {
                return [
                    'tipo' => 'catalogo',
                    'solicitud' => $solicitud,
                    'tema' => null,
                    'respuesta' => 'El valor mínimo supera el máximo. Dime el rango correcto y mantendré la categoría que estamos buscando.',
                    'productos' => [],
                ];
            }

            $productos = $this->buscarProductos($solicitud);
            $presupuesto = $this->describirRango($solicitud);
            $detalle = $solicitud['material'] ? ' de ' . $solicitud['material'] : '';
            $categoria = $solicitud['categoria']
                ? ' ' . ($solicitud['etiquetaCategoria'] ?? $solicitud['categoria'])
                : ' productos';
            $respuesta = count($productos) > 0
                ? 'Encontré ' . count($productos) . ' ' . (count($productos) === 1 ? 'opción' : 'opciones')
                    . ' de' . $categoria . $detalle . $presupuesto . '. Toca una para ver sus detalles:'
                : 'No encontré productos disponibles de' . $categoria . $detalle . $presupuesto
                    . '. Puedes cambiar el rango y conservaré esta búsqueda.';

            return [
                'tipo' => 'catalogo',
                'solicitud' => $solicitud,
                'tema' => null,
                'respuesta' => $respuesta,
                'productos' => $productos,
            ];
        }

        $tema = self::buscarTema($texto);
        return [
            'tipo' => 'respuesta',
            'solicitud' => $anterior,
            'tema' => $tema,
            'respuesta' => $tema['respuesta'],
            'productos' => [],
        ];
    }

    /** Removes case, accents and repeated whitespace before matching Spanish phrases. */
    public static function normalizarTexto(string $texto): string
    {
        $texto = strtr($texto, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'ü' => 'u', 'ñ' => 'n',
            'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u',
            'Ü' => 'u', 'Ñ' => 'n',
        ]);
        $texto = strtolower($texto);
        return preg_replace('/\s+/u', ' ', $texto) ?? $texto;
    }

    /**
     * Extracts product intent and merges relative price requests with prior context.
     *
     * @return array|null Search filters, or null when the message is not a catalog query.
     */
    public static function interpretarSolicitud(string $mensaje, ?array $anterior = null): ?array
    {
        $anterior = self::sanitizarContexto($anterior);
        $texto = self::normalizarTexto($mensaje);
        $categoriaDetectada = self::detectarCategoria($texto);
        $cambioCategoria = $categoriaDetectada !== null
            && !empty($anterior['categoria'])
            && $categoriaDetectada['id'] !== $anterior['categoria'];
        $contexto = $cambioCategoria
            ? [
                'material' => $anterior['material'] ?? null,
                'orden' => 'precio-asc',
                'minimo' => null,
                'maximo' => null,
            ]
            : $anterior;

        $materialDetectado = preg_match('/\b(plata|plateado|plateada|plateados|plateadas|silver|925|sterling)\b/u', $texto)
            ? 'plata'
            : (preg_match('/\b(oro|dorado|dorada|dorados|doradas|gold|18k|14k|24k)\b/u', $texto) ? 'oro' : null);
        $rango = self::extraerRangoPrecio($texto, $contexto);
        $buscarCatalogo = preg_match(
            '/\b(?:ver|mostrar|muestrame|busco|buscar|comprar|quiero|tienen|hay)\s+(?:me\s+)?(?:un|una|el|la|los|las)?\s*(?:producto|productos|joya|joyas|catalogo|opciones)\b/u',
            $texto
        ) === 1;
        $seguimiento = (!empty($contexto['categoria']) || !empty($contexto['material']))
            && preg_match('/\b(?:opcion(?:es)?|otro producto|otra joya|otro anillo|otra cadena|otro reloj|otro perfume|mas barato(?:s)?|mas caro(?:s)?|de ese|de esa|de esos|de esas|ese mismo|esa misma)\b/u', $texto);

        if ($categoriaDetectada === null && $materialDetectado === null && $rango === null && !$buscarCatalogo && !$seguimiento) {
            return null;
        }

        $minimo = $rango['minimo'] ?? $contexto['minimo'] ?? null;
        $maximo = $rango['maximo'] ?? $contexto['maximo'] ?? null;
        $orden = preg_match('/\bmas caro(?:s)?\b/u', $texto)
            ? 'precio-desc'
            : (preg_match('/\bmas barato(?:s)?\b/u', $texto) ? 'precio-asc' : ($contexto['orden'] ?? 'precio-asc'));

        return [
            'categoria' => $categoriaDetectada['id'] ?? $contexto['categoria'] ?? null,
            'etiquetaCategoria' => $categoriaDetectada['etiqueta'] ?? $contexto['etiquetaCategoria'] ?? null,
            'material' => $materialDetectado ?? $contexto['material'] ?? null,
            'minimo' => $minimo,
            'maximo' => $maximo,
            'orden' => $orden,
            'rangoInvalido' => $minimo !== null && $maximo !== null && $minimo > $maximo,
        ];
    }

    /** Whitelists context fields received from the browser before using them in filters. */
    private static function sanitizarContexto(?array $anterior): ?array
    {
        if ($anterior === null) {
            return null;
        }
        $categoria = $anterior['categoria'] ?? null;
        if (!is_string($categoria) || !isset(self::CATEGORIAS[$categoria])) {
            $categoria = null;
        }
        $material = in_array($anterior['material'] ?? null, ['oro', 'plata'], true)
            ? $anterior['material']
            : null;
        $limite = static function ($valor): ?int {
            return is_numeric($valor) && (float)$valor >= 0 && is_finite((float)$valor)
                ? (int)$valor
                : null;
        };
        $orden = in_array($anterior['orden'] ?? null, ['precio-asc', 'precio-desc'], true)
            ? $anterior['orden']
            : 'precio-asc';
        return [
            'categoria' => $categoria,
            'etiquetaCategoria' => $categoria ? self::CATEGORIAS[$categoria]['etiqueta'] : null,
            'material' => $material,
            'minimo' => $limite($anterior['minimo'] ?? null),
            'maximo' => $limite($anterior['maximo'] ?? null),
            'orden' => $orden,
        ];
    }

    /** Queries active in-stock products and returns the best four matches for the request. */
    private function buscarProductos(array $solicitud): array
    {
        $condiciones = ['activo = 1', 'stock > 0'];
        $parametros = [];

        if ($solicitud['minimo'] !== null) {
            $condiciones[] = 'precio >= :minimo';
            $parametros[':minimo'] = $solicitud['minimo'];
        }
        if ($solicitud['maximo'] !== null) {
            $condiciones[] = 'precio <= :maximo';
            $parametros[':maximo'] = $solicitud['maximo'];
        }
        if ($solicitud['categoria'] !== null) {
            $categoria = self::CATEGORIAS[$solicitud['categoria']];
            $coincidencias = [];
            foreach ($categoria['palabras'] as $indice => $palabra) {
                $parametro = ':categoria_' . $indice;
                $coincidencias[] = "LOWER(CONCAT_WS(' ', nombre, categoria, descripcion)) LIKE {$parametro}";
                $parametros[$parametro] = '%' . $palabra . '%';
            }
            $condiciones[] = '(' . implode(' OR ', $coincidencias) . ')';
        }
        if ($solicitud['material'] !== null) {
            $condiciones[] = "LOWER(CONCAT_WS(' ', material, descripcion)) LIKE :material";
            $parametros[':material'] = '%' . $solicitud['material'] . '%';
        }

        $orden = $solicitud['orden'] === 'precio-desc' ? 'DESC' : 'ASC';
        $productos = $this->db->select(
            'SELECT id, sku, nombre, categoria, material, descripcion, imagen_url, precio, stock
             FROM productos WHERE ' . implode(' AND ', $condiciones) . "
             ORDER BY precio {$orden}, id ASC LIMIT 100",
            $parametros
        );
        if ($solicitud['categoria'] !== null) {
            $productos = array_values(array_filter($productos, static function (array $producto) use ($solicitud): bool {
                $categoriaEnNombre = self::detectarCategoria(
                    self::normalizarTexto((string)($producto['nombre'] ?? ''))
                );
                return $categoriaEnNombre === null || $categoriaEnNombre['id'] === $solicitud['categoria'];
            }));
        }
        return array_slice($productos, 0, 4);
    }

    /** Maps catalog synonyms in a normalized phrase to one supported product category. */
    private static function detectarCategoria(string $texto): ?array
    {
        foreach (self::CATEGORIAS as $id => $categoria) {
            foreach ($categoria['palabras'] as $palabra) {
                if (!preg_match('/\b' . preg_quote($palabra, '/') . '\b/u', $texto)) {
                    continue;
                }
                if ($palabra === 'dije' && preg_match('/\b(?:te\s+)?dije\s+(?:uno|una|que|con|por)\b/u', $texto)) {
                    continue;
                }
                return ['id' => $id, 'etiqueta' => $categoria['etiqueta']];
            }
        }
        return null;
    }

    /** Reads explicit/relative COP limits while preserving unspecified prior bounds. */
    private static function extraerRangoPrecio(string $texto, ?array $anterior): ?array
    {
        $rangoAnterior = $anterior !== null
            && (($anterior['minimo'] ?? null) !== null || ($anterior['maximo'] ?? null) !== null);
        $entre = self::capturar('/(?:entre|de)\s*' . self::MONTO . '\s*(?:y|a|hasta)\s*' . self::MONTO . '/u', $texto);
        if ($entre !== null) {
            $unidad = $entre[2] ?? $entre[4] ?? '';
            $inferir = $rangoAnterior || (empty($entre[2]) && empty($entre[4]));
            $minimo = self::convertirMonto($entre[1], $entre[2] ?: $unidad, $inferir);
            $maximo = self::convertirMonto($entre[3], $entre[4] ?: $unidad, $inferir);
            if ($minimo !== null && $maximo !== null) {
                return ['minimo' => $minimo, 'maximo' => $maximo];
            }
        }

        $inferior = self::capturar('/' . self::LIMITE_INFERIOR . '\s*' . self::MONTO . '/u', $texto);
        $superior = self::capturar('/' . self::LIMITE_SUPERIOR . '\s*' . self::MONTO . '/u', $texto);
        if ($inferior !== null || $superior !== null) {
            $unidad = $inferior[2] ?? $superior[2] ?? '';
            $inferir = $rangoAnterior || $unidad === '';
            return [
                'minimo' => $inferior !== null
                    ? self::convertirMonto($inferior[1], $inferior[2] ?: $unidad, $inferir)
                    : ($anterior['minimo'] ?? null),
                'maximo' => $superior !== null
                    ? self::convertirMonto($superior[1], $superior[2] ?: $unidad, $inferir)
                    : ($anterior['maximo'] ?? null),
            ];
        }

        $aproximado = self::capturar('/(?:mas\s+o\s+menos|aproximadamente|alrededor\s+de)\s*' . self::MONTO . '/u', $texto);
        if ($aproximado !== null) {
            $valor = self::convertirMonto($aproximado[1], $aproximado[2] ?? '', $rangoAnterior);
            if ($valor !== null) {
                return ['minimo' => max(0, (int)round($valor * 0.9)), 'maximo' => (int)round($valor * 1.1)];
            }
        }

        $presupuesto = self::capturar('/presupuesto(?:\s+(?:de|maximo))?\s*' . self::MONTO . '/u', $texto);
        $precio = $presupuesto ?? self::capturar('/(?:cuesta|cueste|vale|valga|precio(?:\s+de)?|por)\s*' . self::MONTO . '/u', $texto);
        if ($precio !== null) {
            $maximo = self::convertirMonto($precio[1], $precio[2] ?? '', $rangoAnterior);
            if ($maximo !== null) {
                return ['minimo' => $anterior['minimo'] ?? null, 'maximo' => $maximo];
            }
        }
        return null;
    }

    /** Runs a PCRE pattern and preserves null values for unmatched optional groups. */
    private static function capturar(string $patron, string $texto): ?array
    {
        if (preg_match($patron, $texto, $coincidencia, PREG_UNMATCHED_AS_NULL) !== 1) {
            return null;
        }
        return $coincidencia;
    }

    /** Converts a natural-language amount such as 300 mil to an integer COP value. */
    private static function convertirMonto(string $cantidad, string $unidad = '', bool $inferirMiles = false): ?int
    {
        if (preg_match('/^\d+[.,]\d{1,2}$/', $cantidad)) {
            $numero = (float)str_replace(',', '.', $cantidad);
        } else {
            $numero = (float)str_replace([',', '.'], '', $cantidad);
        }
        if (!is_finite($numero)) {
            return null;
        }
        if (preg_match('/^(m|millon|millones)$/', $unidad)) {
            return (int)round($numero * 1000000);
        }
        if (preg_match('/^(mil|k)$/', $unidad)) {
            return (int)round($numero * 1000);
        }
        if ($unidad === '' && ($inferirMiles || $numero < 10000) && $numero > 0) {
            return (int)round($numero * 1000);
        }
        return (int)round($numero);
    }

    /** Formats the active price limits for the customer's response text. */
    private static function describirRango(array $solicitud): string
    {
        $minimo = $solicitud['minimo'];
        $maximo = $solicitud['maximo'];
        if ($minimo !== null && $maximo !== null) {
            return ' entre $' . number_format($minimo, 0, ',', '.') . ' y $' . number_format($maximo, 0, ',', '.');
        }
        if ($minimo !== null) {
            return ' desde $' . number_format($minimo, 0, ',', '.');
        }
        if ($maximo !== null) {
            return ' hasta $' . number_format($maximo, 0, ',', '.');
        }
        return '';
    }

    /** Selects a FAQ topic by configured priority, or returns the general guidance. */
    private static function buscarTema(string $texto): array
    {
        $temas = [
            [
                'palabras' => ['hola', 'buenas', 'buen dia', 'buenas tardes', 'buenas noches', 'que tal', 'saludos'],
                'respuesta' => '¡Hola! Soy el asistente de Luxor Collection. Cuéntame, ¿qué estás buscando hoy?',
                'sugerencias' => ['Ver productos', 'Medios de pago', 'Envíos', 'Garantía'],
            ],
            [
                'palabras' => ['talla', 'tallas', 'medida', 'numero', 'grande', 'pequeño'],
                'respuesta' => 'Manejamos tallas de anillo desde la 14 hasta la 21. Si no encuentras tu talla, podemos evaluar opciones especiales.',
                'sugerencias' => ['Ver anillos', 'Largos de cadena', 'Contactar asesor'],
            ],
            [
                'palabras' => ['largo', 'largos', '35', '40', '45', '50', '60', 'centimetros', 'cm'],
                'respuesta' => "Nuestras cadenas vienen en estos largos:\n• 35 cm – Ajustada al cuello\n• 40 cm – Base del cuello\n• 45 cm – Caída media (la más popular)\n• 50 cm – Caída baja\n• 60 cm – Caída larga\n¿Cuál te llama más la atención?",
                'sugerencias' => ['Ver cadenas', 'Precios', 'Materiales'],
            ],
            [
                'palabras' => ['envio', 'envios', 'domicilio', 'entrega', 'enviar', 'llegar'],
                'respuesta' => 'El envío cuesta $15.000 cuando el subtotal es de hasta $500.000 y es gratis por encima de ese valor. Los tiempos estimados son 7 días estándar, 5 prioritario o 3 express.',
                'sugerencias' => ['Rastrear pedido', 'Formas de pago', 'Comprar ahora'],
            ],
            [
                'palabras' => ['contra entrega', 'nequi', 'daviplata', 'tarjeta', 'transferencia', 'pago', 'pagos', 'credito', 'debito'],
                'respuesta' => 'En el checkout puedes elegir pago contraentrega, tarjeta o transferencia bancaria, según las opciones habilitadas para tu compra.',
                'sugerencias' => ['Comprar ahora', 'Envíos', 'Garantía'],
            ],
            [
                'palabras' => ['rastrear', 'guia', 'seguimiento', 'pedido', 'donde esta'],
                'respuesta' => 'Puedes consultar el estado desde Mis pedidos. También puedes usar el número de orden o guía en la página de rastreo.',
                'sugerencias' => ['Ir a rastreo', 'Contactar asesor'],
            ],
            [
                'palabras' => ['asesor', 'persona', 'humano', 'agente', 'hablar', 'telefono', 'llamar', 'whatsapp'],
                'respuesta' => 'Claro, puedes comunicarte con un asesor especializado para recibir ayuda personal.',
                'sugerencias' => [],
            ],
            [
                'palabras' => ['garantia', 'certificado', 'autenticidad', 'original'],
                'respuesta' => 'Consulta las condiciones de garantía y autenticidad en la ficha del producto o con un asesor antes de comprar.',
                'sugerencias' => ['Devoluciones', 'Comprar ahora', 'Contactar asesor'],
            ],
            [
                'palabras' => ['devolucion', 'cambio', 'reembolso', 'cancelar'],
                'respuesta' => 'Para revisar un cambio, devolución o cancelación, contacta a un asesor con tu número de orden.',
                'sugerencias' => ['Contactar asesor', 'Garantía', 'Comprar ahora'],
            ],
            [
                'palabras' => ['stock', 'disponible', 'disponibilidad', 'agotado'],
                'respuesta' => 'El catálogo muestra únicamente la disponibilidad actual. La existencia puede cambiar mientras completas la compra.',
                'sugerencias' => ['Ver productos', 'Contactar asesor'],
            ],
            [
                'palabras' => ['taller', 'personalizado', 'diseño', 'especial', 'a medida'],
                'respuesta' => 'Para consultar diseños personalizados o ajustes especiales, contacta directamente con un asesor.',
                'sugerencias' => ['Contactar asesor', 'Ver productos', 'Precios'],
            ],
            [
                'palabras' => ['precio', 'precios', 'costo', 'costos', 'valor', 'cuanto', 'cuesta', 'vale', 'economico', 'barato', 'caro'],
                'respuesta' => 'Los precios dependen del producto y se muestran en el catálogo. Dime qué buscas y tu presupuesto para mostrarte opciones disponibles.',
                'sugerencias' => ['Menos de $1.000.000', 'Entre $1M y $3M', 'Ver productos'],
            ],
            [
                'palabras' => ['oro', '18k', '24k', 'quilates', 'ley'],
                'respuesta' => 'Los materiales y su pureza aparecen en la información de cada producto. Puedo ayudarte a encontrar piezas de oro.',
                'sugerencias' => ['Ver productos', 'Precios', 'Garantía'],
            ],
            [
                'palabras' => ['plata', '925', 'sterling'],
                'respuesta' => 'Puedo buscar productos de plata disponibles en el catálogo. ¿Quieres ver opciones o tienes un presupuesto?',
                'sugerencias' => ['Ver productos', 'Precios'],
            ],
            [
                'palabras' => ['anillo', 'anillos', 'argolla', 'sortija'],
                'respuesta' => 'Puedo buscar anillos disponibles y filtrar por material o presupuesto. ¿Qué estilo o rango de precio prefieres?',
                'sugerencias' => ['Tallas disponibles', 'Ver anillos', 'Precios'],
            ],
            [
                'palabras' => ['cadena', 'cadenas', 'eslabon', 'gargantilla'],
                'respuesta' => 'Puedo buscar cadenas y collares disponibles por precio o material. ¿Qué estás buscando?',
                'sugerencias' => ['Largos disponibles', 'Ver cadenas', 'Precios'],
            ],
            [
                'palabras' => ['reloj', 'relojes'],
                'respuesta' => 'Puedo mostrarte los relojes disponibles en el catálogo. ¿Buscas alguna característica o rango de precio?',
                'sugerencias' => ['Ver relojes', 'Precios', 'Garantía'],
            ],
            [
                'palabras' => ['perfume', 'perfumes', 'colonia', 'fragancia'],
                'respuesta' => 'Puedo mostrarte los perfumes disponibles en el catálogo. ¿Buscas algún tipo en particular?',
                'sugerencias' => ['Ver perfumes', 'Precios', 'Envíos'],
            ],
            [
                'palabras' => ['pulsera', 'arete', 'pendiente', 'candonga', 'dije'],
                'respuesta' => 'Puedo buscar esa categoría en el catálogo y mostrarte opciones disponibles.',
                'sugerencias' => ['Ver productos', 'Precios'],
            ],
        ];

        $prioridad = [
            'asesor', 'humano', 'whatsapp', 'rastrear', 'seguimiento', 'guia',
            'envio', 'domicilio', 'entrega', 'contra entrega', 'nequi', 'daviplata',
            'tarjeta', 'transferencia', 'pago', 'devolucion', 'reembolso', 'garantia',
            'certificado', 'stock', 'disponibilidad', 'personalizado', 'diseño',
            'a medida', 'talla', 'largo', 'centimetros', 'oro', 'plata', 'precio',
        ];
        foreach ($prioridad as $palabra) {
            $palabraNormalizada = self::normalizarTexto($palabra);
            if (str_contains($texto, $palabraNormalizada)) {
                foreach ($temas as $tema) {
                    foreach ($tema['palabras'] as $termino) {
                        if ($palabraNormalizada === self::normalizarTexto($termino)) {
                            return $tema;
                        }
                    }
                }
            }
        }
        foreach ($temas as $tema) {
            foreach ($tema['palabras'] as $palabra) {
                if (str_contains($texto, self::normalizarTexto($palabra))) {
                    return $tema;
                }
            }
        }
        return [
            'respuesta' => '¡Gracias por tu mensaje! Puedo orientarte sobre productos, precios, envíos y pagos. Cuéntame qué necesitas.',
            'sugerencias' => ['Ver productos', 'Medios de pago', 'Envíos', 'Hablar con asesor'],
        ];
    }
}
