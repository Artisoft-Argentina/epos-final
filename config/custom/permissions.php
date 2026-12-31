<?php

return [
    /**
     * Mapa de roles → permisos.
     *
     * El nombre del permiso tiene que coincidir con el string del middleware
     * `can:` de la ruta en web.php — NO necesariamente con el `->name()` de la
     * ruta. En el módulo de ventas ya no coinciden: las rutas se pasaron a
     * inglés (`sales.index`) y los permisos quedaron en español
     * (`can:ventas.index`), a propósito.
     *
     * Los permisos se conservan en español porque están desplegados en
     * producción: renombrarlos obliga a coordinar una migración por tenant con
     * el deploy del código, y en la ventana entre ambos los usuarios comen 403
     * sin que nada quede registrado como error. El beneficio sería sólo
     * estético — nadie fuera del equipo ve estos identificadores.
     *
     * Por eso, al agregar un permiso nuevo: **seguí la convención en español**,
     * aunque la ruta esté en inglés. Mezclar los dos idiomas acá es peor que
     * cualquiera de los dos por separado, porque deja de haber una regla.
     */
    'superadmin' => [
        // Acceso total vía Gate::before en AppServiceProvider
    ],

    'admin' => [
        // Dashboard
        'dashboard',
        'admin.dashboard',
        'dashboard.export',

        // Usuarios y roles
        'users.index',
        'users.create',
        'users.store',
        'users.show',
        'users.edit',
        'users.update',
        'users.destroy',
        'roles.index',
        'roles.create',
        'roles.store',
        'roles.show',
        'roles.edit',
        'roles.update',
        'roles.destroy',
        'empresa.index',
        'empresa.store',
        'activity-log.index',

        // Catálogo
        'categories.index',
        'categories.store',
        'categories.show',
        'categories.update',
        'categories.destroy',
        'categories.toggle-active',
        'brands.index',
        'brands.store',
        'brands.show',
        'brands.update',
        'brands.destroy',
        'brands.toggle-active',
        'products.index',
        'products.create',
        'products.store',
        'products.show',
        'products.edit',
        'products.update',
        'products.destroy',
        'products.toggle-active',
        'products.images.store',
        'products.images.destroy',
        'products.images.set-primary',
        'products.images.order',
        'products.barcode',
        'products.qr',
        'products.codes',
        'products.print-labels',
        'products.movements',
        'products.stock-by-warehouse',
        'suppliers.index',
        'suppliers.create',
        'suppliers.store',
        'suppliers.show',
        'suppliers.edit',
        'suppliers.update',
        'suppliers.destroy',

        // Inventario y órdenes
        'orders.index',
        'orders.create',
        'orders.store',
        'orders.show',
        'orders.edit',
        'orders.update',
        'orders.destroy',
        'orders.products',
        'orders.convert-inventory',
        'inventarios.index',
        'inventarios.show',
        'inventarios.create',
        'inventarios.store',
        'inventarios.edit',
        'inventarios.update',
        'inventarios.destroy',
        'inventarios.reconcile-all',
        'inventarios.reconcile',
        'inventarios.adjust',
        'almacenes.index',
        'almacenes.create',
        'almacenes.store',
        'almacenes.show',
        'almacenes.edit',
        'almacenes.update',
        'almacenes.destroy',

        // Puntos de venta, transferencias, listas de precios
        'puntos-venta.index',
        'puntos-venta.create',
        'puntos-venta.store',
        'puntos-venta.show',
        'puntos-venta.edit',
        'puntos-venta.update',
        'puntos-venta.destroy',
        'puntos-venta.set-active',
        'transferencias.index',
        'transferencias.create',
        'transferencias.store',
        'transferencias.show',
        'transferencias.destroy',
        'transferencias.dispatch',
        'transferencias.receive',
        'transferencias.cancel',
        'price-lists.index',
        'price-lists.store',
        'price-lists.show',
        'price-lists.update',
        'price-lists.destroy',
        'price-lists.recalculate',
        'price-lists.override-price',

        // Ventas, presupuestos, clientes (compartido con vendedor)
        'ventas.index',
        'ventas.create',
        'ventas.store',
        'ventas.show',
        'ventas.edit',
        'ventas.update',
        'ventas.destroy',
        'ventas.recibo',
        'presupuestos.index',
        'presupuestos.create',
        'presupuestos.store',
        'presupuestos.show',
        'presupuestos.edit',
        'presupuestos.update',
        'presupuestos.destroy',
        'presupuestos.convertir-venta',
        'customers.index',
        'customers.create',
        'customers.store',
        'customers.show',
        'customers.edit',
        'customers.update',
        'customers.toggle-active',
        'customers.link-user',
        'customers.unlink-user',
        'customers.merge',
        'customers.export-excel',
        'customers.export-pdf',
        'scanner.index',
        'scanner.buscar',
        'afip.authorize',
        'notas-credito.store',
        'afip.consultar-cuit',
        'facturas.pdf',

        // Pagos y entregas
        'pagos.create',
        'pagos.store',
        'pagos.destroy',
        'entregas.index',
        'entregas.create',
        'entregas.store',
        'entregas.marcar-entregada',
        'entregas.cancelar',
        'entregas.update-warehouse',
        'entregas.destroy',

        // IA y asistentes
        'chat.index',
        'chat.send',
        'asistente-compras.index',
        'asistente-compras.process',
        'asistente-compras.add-inventory',

        // Settings
        'profile.edit',
        'profile.update',
        'profile.destroy',
        'password.edit',
        'password.update',
        'appearance',
        'telegram',
        'telegram.verify',
        'afip.settings',
        'afip.upload',
        'afip.health',
        'mercadopago.settings',
        'mercadopago.update',
        'design-system',
    ],

    'vendedor' => [
        'user.dashboard',

        // Ventas y presupuestos
        'ventas.index',
        'ventas.create',
        'ventas.store',
        'ventas.show',
        'ventas.edit',
        'ventas.update',
        'ventas.destroy',
        'ventas.recibo',
        'presupuestos.index',
        'presupuestos.create',
        'presupuestos.store',
        'presupuestos.show',
        'presupuestos.edit',
        'presupuestos.update',
        'presupuestos.destroy',
        'presupuestos.convertir-venta',

        // Clientes
        'customers.index',
        'customers.create',
        'customers.store',
        'customers.show',
        'customers.edit',
        'customers.update',
        'customers.toggle-active',
        'customers.export-excel',
        'customers.export-pdf',

        // Inventario (lectura)
        'inventarios.index',
        'inventarios.show',
        'products.stock-by-warehouse',

        // Transferencias
        'transferencias.index',
        'transferencias.create',
        'transferencias.store',
        'transferencias.show',
        'transferencias.destroy',

        // Pagos y entregas
        'pagos.create',
        'pagos.store',
        'pagos.destroy',
        'entregas.index',
        'entregas.create',
        'entregas.store',
        'entregas.marcar-entregada',
        'entregas.cancelar',
        'entregas.update-warehouse',
        'entregas.destroy',

        // Scanner
        'scanner.index',
        'scanner.buscar',

        // AFIP y facturas
        'afip.authorize',
        'afip.consultar-cuit',
        'facturas.pdf',

        // IA
        'chat.index',
        'chat.send',
        'telegram',
        'telegram.verify',

        // Settings personales
        'profile.edit',
        'profile.update',
        'profile.destroy',
        'password.edit',
        'password.update',
        'appearance',
    ],

    'cliente' => [
        'dashboard',
        'client.dashboard',
        'client.profile',
        'client.profile.update',

        // E-commerce
        'shop.index',
        'shop.show',
        'cart.add',
        'cart.index',
        'cart.clear',
        'cart.update',
        'cart.remove',
        'checkout.index',
        'checkout.payment',
        'checkout.success',
        'checkout.failure',
        'checkout.pending',
        'user.purchases',
        'payment.status',

        // Settings personales
        'profile.edit',
        'profile.update',
        'profile.destroy',
        'password.edit',
        'password.update',
        'appearance',
    ],
];
