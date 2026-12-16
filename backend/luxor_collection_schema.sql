-- Luxor Collection schema-only database definition.
-- Contains DDL only; no rows, seed data, accounts, credentials, or test records.
-- Import only into a newly created, empty database.

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";

SET NAMES utf8mb4;

SET time_zone = "+00:00";

CREATE TABLE `alertas_admin` (
  `id` int(11) NOT NULL,
  `tipo` enum('stock_critico','discrepancia_recaudo','packaging_agotado','incidencia_calidad') NOT NULL,
  `nivel` enum('info','warning','critical') DEFAULT 'warning',
  `titulo` varchar(255) NOT NULL,
  `descripcion` text NOT NULL,
  `datos_extra` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`datos_extra`)),
  `leida` tinyint(1) DEFAULT 0,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `auditoria` (
  `id` int(11) NOT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `accion` varchar(100) NOT NULL,
  `estado` varchar(50) NOT NULL,
  `detalles` text DEFAULT NULL,
  `ip` varchar(45) NOT NULL,
  `fecha` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `auditoria_cambios` (
  `id` int(11) NOT NULL COMMENT 'ID ?nico del registro de auditor?a',
  `tabla_afectada` varchar(100) NOT NULL COMMENT 'Nombre de la tabla modificada (productos, usuarios, etc)',
  `registro_id` int(11) NOT NULL COMMENT 'ID del registro modificado en la tabla',
  `tipo_cambio` enum('INSERT','UPDATE','DELETE') NOT NULL COMMENT 'Tipo de operaci?n realizada',
  `datos_anteriores` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Datos antes del cambio en formato JSON' CHECK (json_valid(`datos_anteriores`)),
  `datos_nuevos` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Datos despu?s del cambio en formato JSON' CHECK (json_valid(`datos_nuevos`)),
  `usuario_id` int(11) DEFAULT NULL COMMENT 'ID del usuario que realiz? el cambio',
  `ip_address` varchar(45) DEFAULT NULL COMMENT 'Direcci?n IP del usuario (soporta IPv6)',
  `descripcion` text DEFAULT NULL COMMENT 'Descripci?n adicional del cambio',
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Fecha y hora exacta del cambio',
  `hash_integridad` varchar(64) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Registro de auditor?a: cambios en datos cr?ticos (INALTERABLE)';

DELIMITER $$
CREATE TRIGGER `no_delete_auditoria` BEFORE DELETE ON `auditoria_cambios` FOR EACH ROW BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'No se permite eliminar auditoria';
END$$

DELIMITER ;
DELIMITER $$
CREATE TRIGGER `no_update_auditoria` BEFORE UPDATE ON `auditoria_cambios` FOR EACH ROW BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'No se permite modificar auditoria';
END$$

DELIMITER ;
CREATE TABLE `auditoria_precios` (
  `id` int(11) NOT NULL,
  `tipo` varchar(50) NOT NULL,
  `proveedor` varchar(100) NOT NULL,
  `valor` decimal(12,4) NOT NULL,
  `exito` tinyint(1) DEFAULT 1,
  `fecha_consulta` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `bom_packaging` (
  `id` int(11) NOT NULL,
  `categoria` varchar(50) DEFAULT NULL,
  `insumo` varchar(50) DEFAULT NULL,
  `cantidad` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `checklist_calidad` (
  `id` int(11) NOT NULL,
  `orden_id` int(11) NOT NULL,
  `inspector_id` int(11) NOT NULL,
  `items_verificacion` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`items_verificacion`)),
  `comentarios` text DEFAULT NULL,
  `aprobado` tinyint(1) DEFAULT 0,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `checklist_fotos` (
  `id` int(11) NOT NULL,
  `checklist_id` int(11) NOT NULL,
  `ruta_foto` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `clientes_saldo` (
  `usuario_id` int(11) NOT NULL,
  `saldo` decimal(12,2) NOT NULL DEFAULT 0.00,
  `actualizado_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `cobertura_cod` (
  `id` int(11) NOT NULL COMMENT 'ID ?nico de la ciudad',
  `ciudad` varchar(100) NOT NULL COMMENT 'Nombre de la ciudad',
  `departamento` varchar(100) NOT NULL COMMENT 'Departamento/Regi?n',
  `codigo_postal` varchar(10) DEFAULT NULL COMMENT 'C?digo postal',
  `permite_cod` tinyint(1) DEFAULT 1 COMMENT 'Permite COD (1=S?, 0=No)',
  `costo_cod` decimal(10,2) DEFAULT 0.00 COMMENT 'Costo adicional del COD',
  `activo` tinyint(1) DEFAULT 1 COMMENT 'Ciudad activa o desactivada',
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Cobertura COD - 20 ciudades principales de Colombia (HT-141, HT-142)';

CREATE TABLE `cola_notificaciones` (
  `id` int(11) NOT NULL,
  `destinatario` varchar(150) NOT NULL,
  `asunto` varchar(255) NOT NULL,
  `cuerpo_html` text NOT NULL,
  `estado` enum('pendiente','enviado','fallido') DEFAULT 'pendiente',
  `intentos` int(11) DEFAULT 0,
  `error_log` text DEFAULT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  `enviado_en` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `conciliaciones_diarias` (
  `id` int(11) NOT NULL,
  `fecha` date DEFAULT NULL,
  `total_registros` int(11) DEFAULT NULL,
  `total_correctos` int(11) DEFAULT NULL,
  `total_con_discrepancia` int(11) DEFAULT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `configuracion` (
  `id` int(11) NOT NULL,
  `clave` varchar(50) DEFAULT NULL,
  `valor` text DEFAULT NULL,
  `tipo` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `discrepancias_recaudo` (
  `id` int(11) NOT NULL,
  `orden_id` int(11) DEFAULT NULL,
  `monto_sistema` decimal(15,2) DEFAULT NULL,
  `monto_recaudado` decimal(15,2) DEFAULT NULL,
  `diferencia` decimal(15,2) DEFAULT NULL,
  `tipo` varchar(50) DEFAULT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `historial_precios` (
  `id` int(11) NOT NULL,
  `producto_id` int(11) NOT NULL,
  `precio_anterior` decimal(10,2) DEFAULT NULL,
  `precio_nuevo` decimal(10,2) DEFAULT NULL,
  `trm_usada` decimal(10,2) DEFAULT NULL,
  `oro_usado` decimal(10,2) DEFAULT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `inventario_packaging` (
  `id` int(11) NOT NULL,
  `insumo` varchar(50) DEFAULT NULL,
  `stock` int(11) DEFAULT NULL,
  `stock_minimo` int(11) DEFAULT 5
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `kyc_documentos` (
  `id` int(11) NOT NULL COMMENT 'ID unico del documento KYC',
  `usuario_id` int(11) DEFAULT NULL COMMENT 'FK a usuarios.id (para sprints futuros)',
  `tipo_documento` varchar(50) NOT NULL COMMENT 'Tipo: CC, CE, Pasaporte, Licencia, TI',
  `numero_documento` varchar(100) NOT NULL COMMENT 'Numero unico del documento',
  `documento_binario` longblob DEFAULT NULL COMMENT 'Archivo binario cifrado del documento',
  `nombre_archivo` varchar(255) DEFAULT NULL COMMENT 'Nombre original del archivo',
  `tamanio_bytes` int(11) DEFAULT NULL COMMENT 'Tamanio del archivo en bytes',
  `hash_documento` varchar(64) DEFAULT NULL COMMENT 'SHA256 del documento para validacion de integridad',
  `estado` enum('pendiente','aprobado','rechazado') DEFAULT 'pendiente' COMMENT 'Estado de validacion',
  `razon_rechazo` text DEFAULT NULL COMMENT 'Motivo del rechazo si aplica',
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Fecha de carga del documento',
  `validado_en` timestamp NULL DEFAULT NULL COMMENT 'Fecha de validacion',
  `admin_validador_id` int(11) DEFAULT NULL COMMENT 'ID del admin que valido el documento'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `kyc_solicitudes` (
  `id` int(11) NOT NULL COMMENT 'ID ?nico de solicitud KYC',
  `usuario_id` int(11) NOT NULL COMMENT 'FK a usuarios.id',
  `orden_id` int(11) DEFAULT NULL COMMENT 'FK a ordenes.id (que dispar? el KYC)',
  `monto_declarado` decimal(15,2) NOT NULL COMMENT 'Monto de la orden que activ? KYC',
  `tipo_documento` varchar(50) NOT NULL COMMENT 'Tipo: CC, CE, Pasaporte, Licencia',
  `numero_documento` varchar(100) NOT NULL COMMENT 'N?mero ?nico del documento',
  `documento_ruta` varchar(255) DEFAULT NULL COMMENT 'Ruta del archivo cifrado en storage',
  `documento_hash` varchar(64) DEFAULT NULL COMMENT 'SHA256 del documento original',
  `estado` enum('pendiente_documento','documento_subido','en_revision','aprobado','rechazado','pendiente','ocr_coincide') DEFAULT 'pendiente_documento' COMMENT 'Estado OCR de coincidencia documental y estados KYC heredados',
  `razon_rechazo` text DEFAULT NULL COMMENT 'Motivo del rechazo si aplica',
  `validado_por_admin_id` int(11) DEFAULT NULL COMMENT 'ID del admin que valid?',
  `fecha_validacion` timestamp NULL DEFAULT NULL COMMENT 'Fecha de validaci?n',
  `intentos_upload` int(11) DEFAULT 0 COMMENT 'N?mero de intentos de upload',
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Solicitudes KYC para compras > $5M (US-016)';

CREATE TABLE `ordenes` (
  `id` int(11) NOT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `producto_id` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `precio_unitario` decimal(10,2) DEFAULT NULL,
  `subtotal` decimal(10,2) DEFAULT NULL,
  `total` decimal(10,2) DEFAULT NULL COMMENT 'Total = subtotal + seguro + flete (HT-137)',
  `estado` varchar(50) NOT NULL DEFAULT 'pendiente',
  `guia_transporte` varchar(50) DEFAULT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
  `seguro_transporte` decimal(10,2) DEFAULT 0.00 COMMENT 'Seguro del 1% sobre valor (US-014)',
  `flete` decimal(10,2) DEFAULT 0.00 COMMENT 'Costo de env?o (3% o gratis)',
  `fecha_entrega_confirmada` datetime DEFAULT NULL,
  `fecha_garantia_vencimiento` datetime DEFAULT NULL,
  `numero_orden` varchar(50) DEFAULT NULL,
  `metodo_pago` varchar(50) DEFAULT NULL,
  `prioridad_envio` varchar(20) NOT NULL DEFAULT 'estandar',
  `dias_entrega` tinyint(3) UNSIGNED NOT NULL DEFAULT 7,
  `fecha_entrega_estimada` datetime DEFAULT NULL,
  `estado_pago` varchar(20) NOT NULL DEFAULT 'pagado',
  `repartidor_id` int(11) DEFAULT NULL,
  `evidencia_entrega` varchar(255) DEFAULT NULL,
  `pago_recibido_en` datetime DEFAULT NULL,
  `pago_recibido_por` int(11) DEFAULT NULL,
  `telefono_envio` varchar(30) DEFAULT NULL,
  `departamento_envio` varchar(100) DEFAULT NULL,
  `ciudad_envio` varchar(100) DEFAULT NULL,
  `direccion_envio` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `repartidor_departamentos` (
  `repartidor_id` int(11) NOT NULL,
  `departamento` varchar(100) NOT NULL,
  `departamento_normalizado` varchar(100) NOT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`repartidor_id`, `departamento_normalizado`),
  KEY `idx_repartidor_departamento_zona` (`departamento_normalizado`, `repartidor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `orden_items` (
  `id` int(11) NOT NULL,
  `orden_id` int(11) NOT NULL,
  `producto_id` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL DEFAULT 1,
  `precio_unitario` decimal(12,2) NOT NULL,
  `subtotal` decimal(12,2) NOT NULL,
  `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `pagos_simulados` (
  `id` int(11) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `orden_id` int(11) DEFAULT NULL,
  `metodo` varchar(20) NOT NULL,
  `total` decimal(12,2) NOT NULL,
  `estado` varchar(20) NOT NULL,
  `detalle_json` text DEFAULT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `correos_envio` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `orden_id` int(11) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `destinatario` varchar(255) NOT NULL,
  `evento` varchar(40) NOT NULL,
  `asunto` varchar(255) NOT NULL,
  `contenido` text NOT NULL,
  `estado` varchar(20) NOT NULL DEFAULT 'simulado',
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_correo_envio_evento` (`orden_id`,`evento`),
  KEY `idx_correo_usuario` (`usuario_id`,`creado_en`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `productos` (
  `id` int(11) NOT NULL COMMENT 'ID ?nico del producto',
  `sku` varchar(100) NOT NULL COMMENT 'C?digo ?nico del cat?logo (Ej: ANILLO-ORO-001)',
  `nombre` varchar(255) NOT NULL COMMENT 'Nombre descriptivo del producto',
  `descripcion` text DEFAULT NULL COMMENT 'Descripci?n detallada',
  `material` varchar(100) NOT NULL COMMENT 'Material (Ej: Oro Blanco Ley.750, Plata Ley.925)',
  `peso_neto` decimal(8,2) NOT NULL COMMENT 'Peso neto en gramos (Validaci?n: > 0)',
  `pureza` varchar(50) NOT NULL COMMENT 'Pureza del material (Ej: 750, 925, 999)',
  `numero_serie` varchar(100) NOT NULL COMMENT 'N?mero ?nico de la pieza para autenticidad',
  `imagen_url` varchar(500) DEFAULT NULL,
  `precio` decimal(10,2) DEFAULT 0.00 COMMENT 'Precio base en COP (Validaci?n: >= 0)',
  `stock` int(11) DEFAULT 0 COMMENT 'Cantidad disponible en bodega (Validaci?n: >= 0)',
  `categoria` varchar(100) DEFAULT NULL COMMENT 'Categor?a del producto (Anillos, Cadenas, Relojes, Perfumes)',
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Fecha de creaci?n',
  `actualizado_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT '?ltima actualizaci?n',
  `es_grabado` tinyint(1) DEFAULT 0,
  `es_personalizado` tinyint(1) DEFAULT 0,
  `costo_produccion` decimal(12,2) DEFAULT NULL,
  `activo` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Producto activo en el catálogo'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `rastreo_ordenes` (
  `id` int(11) NOT NULL,
  `orden_id` int(11) NOT NULL,
  `estado` varchar(100) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `fecha` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `rate_limiting` (
  `id` int(11) NOT NULL COMMENT 'ID unico del registro de rate limiting',
  `email` varchar(255) NOT NULL COMMENT 'Email del usuario que intenta login',
  `ip_address` varchar(45) NOT NULL COMMENT 'Direccion IP desde donde se intenta el login',
  `intentos` int(11) DEFAULT 1 COMMENT 'Numero de intentos fallidos acumulados',
  `bloqueado_hasta` timestamp NULL DEFAULT NULL COMMENT 'Fecha y hora hasta cuando la cuenta esta bloqueada (30 minutos)',
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Fecha y hora del primer intento fallido',
  `actualizado_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Ultima actualizacion del registro'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Rate limiting: Registra intentos fallidos de login';

CREATE TABLE `recaudos_coordinadora` (
  `id` int(11) NOT NULL,
  `numero_guia` varchar(50) DEFAULT NULL,
  `orden_id` int(11) DEFAULT NULL,
  `monto_recaudado` decimal(15,2) DEFAULT NULL,
  `fecha_recaudo` date DEFAULT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `solicitudes_devolucion` (
  `id` int(11) NOT NULL,
  `orden_id` int(11) NOT NULL,
  `motivo` text NOT NULL,
  `es_defecto` tinyint(1) DEFAULT 0,
  `estado` enum('pendiente','aprobado','rechazado') DEFAULT 'pendiente',
  `razon_rechazo` text DEFAULT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `solicitudes_garantia` (
  `id` int(11) NOT NULL,
  `orden_id` int(11) NOT NULL,
  `motivo` text DEFAULT NULL,
  `estado` enum('pendiente','aprobado','rechazado') DEFAULT 'pendiente',
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `usuarios` (
  `id` int(11) NOT NULL COMMENT 'ID ?nico del usuario',
  `email` varchar(255) NOT NULL COMMENT 'Email ?nico del usuario',
  `nombre` varchar(255) NOT NULL COMMENT 'Nombre completo',
  `telefono` varchar(30) DEFAULT NULL,
  `documento_normalizado` varchar(100) DEFAULT NULL,
  `telefono_normalizado` varchar(20) DEFAULT NULL,
  `departamento` varchar(100) DEFAULT NULL,
  `ciudad` varchar(100) DEFAULT NULL,
  `direccion` varchar(255) DEFAULT NULL,
  `contrasena` varchar(255) NOT NULL COMMENT 'Password hasheado (bcrypt)',
  `password_hash` varchar(255) DEFAULT NULL COMMENT 'Password hasheado con bcrypt cost 12',
  `intentos_fallidos` int(11) DEFAULT 0 COMMENT 'Contador de intentos fallidos de login',
  `bloqueado_hasta` timestamp NULL DEFAULT NULL COMMENT 'Fecha/hora hasta cuando la cuenta esta bloqueada',
  `ultimo_login` timestamp NULL DEFAULT NULL COMMENT 'Fecha/hora del ultimo login exitoso',
  `ultimo_ip` varchar(45) DEFAULT NULL COMMENT 'IP del ultimo login',
  `rol` enum('cliente','admin','repartidor') NOT NULL DEFAULT 'cliente',
  `activo` tinyint(1) DEFAULT 1 COMMENT 'Usuario activo o desactivado',
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Fecha de registro',
  `actualizado_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT '?ltima actualizaci?n',
  UNIQUE KEY `uq_usuarios_documento_normalizado` (`documento_normalizado`),
  UNIQUE KEY `uq_usuarios_telefono_normalizado` (`telefono_normalizado`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Usuarios del sistema (Sprint 3+)';

CREATE TABLE `variantes_productos` (
  `id` int(11) NOT NULL COMMENT 'ID ?nico de la variante',
  `producto_id` int(11) NOT NULL COMMENT 'FK a productos.id',
  `tipo_variante` varchar(100) NOT NULL COMMENT 'Tipo de variante (diametro_mm, largo_cm, color, etc)',
  `valor_variante` varchar(100) NOT NULL COMMENT 'Valor espec?fico de la variante',
  `peso_adicional` decimal(8,2) DEFAULT 0.00 COMMENT 'Peso adicional por variante en gramos (Validaci?n: >= 0)',
  `precio_adicional` decimal(10,2) DEFAULT 0.00 COMMENT 'Precio adicional por variante en COP (Validaci?n: >= 0)',
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Fecha de creaci?n'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `alertas_admin`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_leida` (`leida`),
  ADD KEY `idx_tipo` (`tipo`),
  ADD KEY `idx_nivel` (`nivel`);

ALTER TABLE `auditoria`
  ADD PRIMARY KEY (`id`),
  ADD KEY `usuario_id` (`usuario_id`,`fecha`),
  ADD KEY `accion` (`accion`,`fecha`);

ALTER TABLE `auditoria_cambios`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tabla_afectada` (`tabla_afectada`),
  ADD KEY `idx_registro_id` (`registro_id`),
  ADD KEY `idx_usuario_id` (`usuario_id`),
  ADD KEY `idx_tipo_cambio` (`tipo_cambio`),
  ADD KEY `idx_creado_en_audit` (`creado_en`);

ALTER TABLE `auditoria_precios`
  ADD PRIMARY KEY (`id`),
  ADD KEY `tipo` (`tipo`,`proveedor`,`fecha_consulta`);

ALTER TABLE `bom_packaging`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `checklist_calidad`
  ADD PRIMARY KEY (`id`),
  ADD KEY `orden_id` (`orden_id`);

ALTER TABLE `checklist_fotos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `checklist_id` (`checklist_id`);

ALTER TABLE `clientes_saldo`
  ADD PRIMARY KEY (`usuario_id`);

ALTER TABLE `cobertura_cod`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_ciudad_departamento` (`ciudad`,`departamento`),
  ADD KEY `idx_permite_cod` (`permite_cod`),
  ADD KEY `idx_activo` (`activo`),
  ADD KEY `idx_ciudad` (`ciudad`),
  ADD KEY `idx_departamento` (`departamento`);

ALTER TABLE `cola_notificaciones`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `conciliaciones_diarias`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `configuracion`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `discrepancias_recaudo`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `historial_precios`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `inventario_packaging`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `kyc_documentos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `numero_documento` (`numero_documento`),
  ADD KEY `idx_usuario_id_kyc` (`usuario_id`),
  ADD KEY `idx_numero_documento_kyc` (`numero_documento`),
  ADD KEY `idx_estado_kyc` (`estado`),
  ADD KEY `idx_creado_en_kyc` (`creado_en`);

ALTER TABLE `kyc_solicitudes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_usuario_id` (`usuario_id`),
  ADD KEY `idx_estado` (`estado`),
  ADD KEY `idx_numero_documento` (`numero_documento`),
  ADD KEY `idx_estado_usuario` (`estado`,`usuario_id`),
  ADD KEY `idx_creado_en` (`creado_en`);

ALTER TABLE `ordenes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `numero_orden` (`numero_orden`),
  ADD KEY `producto_id` (`producto_id`),
  ADD KEY `idx_seguro_transporte` (`seguro_transporte`),
  ADD KEY `idx_flete` (`flete`),
  ADD KEY `idx_ordenes_usuario` (`usuario_id`),
  ADD KEY `idx_ordenes_estado` (`estado`),
  ADD KEY `idx_ordenes_fecha` (`fecha_creacion`),
  ADD KEY `idx_ordenes_repartidor_estado` (`repartidor_id`,`estado`),
  ADD KEY `idx_ordenes_entrega_estimada` (`fecha_entrega_estimada`),
  ADD KEY `idx_ordenes_departamento_envio` (`departamento_envio`);

ALTER TABLE `orden_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `orden_id` (`orden_id`),
  ADD KEY `producto_id` (`producto_id`);

ALTER TABLE `pagos_simulados`
  ADD PRIMARY KEY (`id`),
  ADD KEY `usuario_id` (`usuario_id`),
  ADD KEY `idx_pagos_orden` (`orden_id`);

ALTER TABLE `productos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `sku` (`sku`),
  ADD KEY `idx_material` (`material`),
  ADD KEY `idx_categoria` (`categoria`),
  ADD KEY `idx_sku` (`sku`),
  ADD KEY `idx_numero_serie` (`numero_serie`),
  ADD KEY `idx_creado_en` (`creado_en`);

ALTER TABLE `rastreo_ordenes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `orden_id` (`orden_id`),
  ADD KEY `fecha` (`fecha`),
  ADD KEY `idx_rastreo_orden_estado` (`orden_id`,`estado`);

ALTER TABLE `rate_limiting`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_email_ip` (`email`,`ip_address`),
  ADD KEY `idx_bloqueado_hasta` (`bloqueado_hasta`),
  ADD KEY `idx_creado_en` (`creado_en`),
  ADD KEY `idx_intentos` (`intentos`);

ALTER TABLE `recaudos_coordinadora`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `solicitudes_devolucion`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `solicitudes_garantia`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `usuarios`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_email_unico` (`email`),
  ADD KEY `idx_bloqueado_hasta` (`bloqueado_hasta`),
  ADD KEY `idx_rol` (`rol`);

ALTER TABLE `variantes_productos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_variante_unica` (`producto_id`,`tipo_variante`,`valor_variante`),
  ADD KEY `idx_producto_id` (`producto_id`),
  ADD KEY `idx_tipo_variante` (`tipo_variante`);

ALTER TABLE `alertas_admin`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `auditoria`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `auditoria_cambios`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'ID ?nico del registro de auditor?a';

ALTER TABLE `auditoria_precios`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `bom_packaging`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `checklist_calidad`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `checklist_fotos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `cobertura_cod`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'ID ?nico de la ciudad';

ALTER TABLE `cola_notificaciones`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `conciliaciones_diarias`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `configuracion`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `discrepancias_recaudo`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `historial_precios`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `inventario_packaging`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `kyc_documentos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'ID unico del documento KYC';

ALTER TABLE `kyc_solicitudes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'ID ?nico de solicitud KYC';

ALTER TABLE `ordenes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `orden_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `pagos_simulados`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `productos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'ID ?nico del producto';

ALTER TABLE `rastreo_ordenes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `rate_limiting`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'ID unico del registro de rate limiting';

ALTER TABLE `recaudos_coordinadora`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `solicitudes_devolucion`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `solicitudes_garantia`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `usuarios`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'ID ?nico del usuario';

ALTER TABLE `variantes_productos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'ID ?nico de la variante';

ALTER TABLE `checklist_calidad`
  ADD CONSTRAINT `checklist_calidad_ibfk_1` FOREIGN KEY (`orden_id`) REFERENCES `ordenes` (`id`);

ALTER TABLE `checklist_fotos`
  ADD CONSTRAINT `checklist_fotos_ibfk_1` FOREIGN KEY (`checklist_id`) REFERENCES `checklist_calidad` (`id`) ON DELETE CASCADE;

ALTER TABLE `clientes_saldo`
  ADD CONSTRAINT `clientes_saldo_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE;

ALTER TABLE `kyc_solicitudes`
  ADD CONSTRAINT `fk_kyc_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`);

ALTER TABLE `ordenes`
  ADD CONSTRAINT `ordenes_ibfk_1` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`);

ALTER TABLE `orden_items`
  ADD CONSTRAINT `orden_items_ibfk_1` FOREIGN KEY (`orden_id`) REFERENCES `ordenes` (`id`),
  ADD CONSTRAINT `orden_items_ibfk_2` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`);

ALTER TABLE `pagos_simulados`
  ADD CONSTRAINT `pagos_simulados_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE;

ALTER TABLE `rastreo_ordenes`
  ADD CONSTRAINT `rastreo_ordenes_ibfk_1` FOREIGN KEY (`orden_id`) REFERENCES `ordenes` (`id`);

ALTER TABLE `variantes_productos`
  ADD CONSTRAINT `variantes_productos_ibfk_1` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`) ON DELETE CASCADE;

CREATE TABLE IF NOT EXISTS `auth_tokens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_auth_tokens_hash` (`token_hash`),
  KEY `idx_auth_tokens_usuario` (`usuario_id`),
  KEY `idx_auth_tokens_expires` (`expires_at`),
  CONSTRAINT `fk_auth_tokens_usuario`
    FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
