import { Button } from '@/components/ui/button';
import { CartProvider } from '@/contexts/CartContext';
import ShopLayout from '@/layouts/shop-layout';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, Minus, Plus, Shield, ShoppingBag, ShoppingCart, Sparkles, Trash2, Truck } from 'lucide-react';

interface CartItem {
    id: string;
    quantity: number;
    available: boolean;
    product: {
        id: string;
        name: string;
        price: number;
        images?: Array<{
            id: string;
            path: string;
            url?: string;
        }>;
    };
}

interface Props {
    cartItems: CartItem[];
}

export default function EcommerceCart({ cartItems }: Props) {
    const total = cartItems.reduce((sum, cartItem) => sum + Number(cartItem.product.price) * cartItem.quantity, 0);
    const hasUnavailable = cartItems.some((cartItem) => !cartItem.available);

    const cartCount = cartItems.reduce((sum, cartItem) => sum + cartItem.quantity, 0);

    const clearCart = () => {
        if (confirm('¿Estas seguro de que quieres vaciar el carrito?')) {
            router.delete('/cart');
        }
    };

    const updateQuantity = (cartItemId: string, newQuantity: number) => {
        if (newQuantity < 1) newQuantity = 1;
        router.patch(
            `/cart/${cartItemId}`,
            {
                quantity: newQuantity,
            },
            {
                preserveScroll: true,
            },
        );
    };

    const removeCartItem = (cartItemId: string) => {
        if (confirm('¿Eliminar este producto del carrito?')) {
            router.delete(`/cart/${cartItemId}`);
        }
    };

    return (
        <CartProvider initialCartItems={cartItems} initialCartCount={cartCount}>
            <ShopLayout title="Carrito de Compras" cartCount={cartCount}>
                <Head title="Carrito de Compras" />

                <div className="container mx-auto px-4 py-8 md:py-12">
                    {/* Header */}
                    <div className="mb-8 flex flex-col items-start justify-between gap-4 md:flex-row md:items-center">
                        <div className="flex items-center gap-3">
                            <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-gradient-to-br from-violet-100 to-indigo-100">
                                <ShoppingBag className="h-6 w-6 text-violet-600" />
                            </div>
                            <div>
                                <h1 className="text-2xl font-bold text-gray-900 md:text-3xl">Carrito de Compras</h1>
                                <p className="text-sm text-gray-500">
                                    {cartCount} {cartCount === 1 ? 'producto' : 'productos'}
                                </p>
                            </div>
                        </div>
                        {cartItems.length > 0 && (
                            <Button
                                variant="outline"
                                onClick={clearCart}
                                className="rounded-xl border-red-200 text-red-500 hover:border-red-300 hover:bg-red-50"
                            >
                                <Trash2 className="mr-2 h-4 w-4" />
                                Vaciar Carrito
                            </Button>
                        )}
                    </div>

                    {cartItems.length === 0 ? (
                        /* Empty Cart State */
                        <div className="py-16 text-center md:py-24">
                            <div className="mx-auto mb-6 flex h-24 w-24 items-center justify-center rounded-full bg-gradient-to-br from-gray-100 to-gray-50">
                                <ShoppingCart className="h-12 w-12 text-gray-400" />
                            </div>
                            <h2 className="mb-3 text-2xl font-bold text-gray-900">Tu carrito esta vacio</h2>
                            <p className="mx-auto mb-8 max-w-md text-gray-500">
                                Parece que aun no has agregado productos. Explora nuestra tienda y encuentra lo que buscas.
                            </p>
                            <Link href="/shop">
                                <Button
                                    size="lg"
                                    className="rounded-xl bg-gradient-to-r from-violet-600 to-indigo-600 px-8 shadow-lg shadow-violet-200 hover:from-violet-700 hover:to-indigo-700"
                                >
                                    Explorar Productos
                                    <ArrowRight className="ml-2 h-5 w-5" />
                                </Button>
                            </Link>
                        </div>
                    ) : (
                        <div className="grid grid-cols-1 gap-8 lg:grid-cols-3">
                            {/* Cart Items */}
                            <div className="space-y-4 lg:col-span-2">
                                {cartItems.map((cartItem) => (
                                    <div
                                        key={cartItem.id}
                                        className="rounded-2xl border border-gray-100 bg-white p-4 shadow-sm transition-shadow hover:shadow-md md:p-6"
                                    >
                                        <div className="flex flex-col items-start gap-4 sm:flex-row sm:items-center">
                                            {/* Image */}
                                            <Link href={`/shop/${cartItem.product.id}`} className="flex-shrink-0">
                                                <div className="h-24 w-24 overflow-hidden rounded-xl bg-gradient-to-br from-gray-100 to-gray-50 md:h-28 md:w-28">
                                                    {cartItem.product.images && cartItem.product.images.length > 0 ? (
                                                        <img
                                                            src={`/storage/${cartItem.product.images[0].path}`}
                                                            alt={cartItem.product.name}
                                                            className="h-full w-full object-cover transition-transform hover:scale-105"
                                                        />
                                                    ) : (
                                                        <div className="flex h-full w-full items-center justify-center">
                                                            <Sparkles className="h-8 w-8 text-gray-400" />
                                                        </div>
                                                    )}
                                                </div>
                                            </Link>

                                            {/* Info */}
                                            <div className="min-w-0 flex-1">
                                                <Link href={`/shop/${cartItem.product.id}`}>
                                                    <h3 className="mb-1 line-clamp-2 font-semibold text-gray-900 transition-colors hover:text-violet-600">
                                                        {cartItem.product.name}
                                                    </h3>
                                                </Link>
                                                <p className="mb-3 text-sm text-gray-500">
                                                    ${Number(cartItem.product.price).toLocaleString('es-AR', { minimumFractionDigits: 2 })} c/u
                                                </p>
                                                {!cartItem.available && (
                                                    <p className="mb-3 text-sm font-medium text-red-600">
                                                        Este artículo ya no está a la venta. Quitalo para poder pagar.
                                                    </p>
                                                )}

                                                {/* Mobile: Price and Actions */}
                                                <div className="flex items-center justify-between sm:hidden">
                                                    <div className="flex items-center gap-2 rounded-xl bg-gray-100 p-1">
                                                        <button
                                                            onClick={() => updateQuantity(cartItem.id, cartItem.quantity - 1)}
                                                            disabled={cartItem.quantity <= 1}
                                                            className="flex h-8 w-8 items-center justify-center rounded-lg transition-colors hover:bg-white disabled:opacity-50"
                                                        >
                                                            <Minus className="h-4 w-4 text-gray-600" />
                                                        </button>
                                                        <span className="w-8 text-center font-semibold text-gray-900">{cartItem.quantity}</span>
                                                        <button
                                                            onClick={() => updateQuantity(cartItem.id, cartItem.quantity + 1)}
                                                            className="flex h-8 w-8 items-center justify-center rounded-lg transition-colors hover:bg-white"
                                                        >
                                                            <Plus className="h-4 w-4 text-gray-600" />
                                                        </button>
                                                    </div>
                                                    <p className="bg-gradient-to-r from-violet-600 to-indigo-600 bg-clip-text text-lg font-bold text-transparent">
                                                        $
                                                        {(Number(cartItem.product.price) * cartItem.quantity).toLocaleString('es-AR', {
                                                            minimumFractionDigits: 2,
                                                        })}
                                                    </p>
                                                </div>
                                            </div>

                                            {/* Desktop: Quantity and Price */}
                                            <div className="hidden items-center gap-6 sm:flex">
                                                <div className="flex items-center gap-2 rounded-xl bg-gray-100 p-1">
                                                    <button
                                                        onClick={() => updateQuantity(cartItem.id, cartItem.quantity - 1)}
                                                        disabled={cartItem.quantity <= 1}
                                                        className="flex h-9 w-9 items-center justify-center rounded-lg transition-colors hover:bg-white disabled:opacity-50"
                                                    >
                                                        <Minus className="h-4 w-4 text-gray-600" />
                                                    </button>
                                                    <span className="w-10 text-center font-semibold text-gray-900">{cartItem.quantity}</span>
                                                    <button
                                                        onClick={() => updateQuantity(cartItem.id, cartItem.quantity + 1)}
                                                        className="flex h-9 w-9 items-center justify-center rounded-lg transition-colors hover:bg-white"
                                                    >
                                                        <Plus className="h-4 w-4 text-gray-600" />
                                                    </button>
                                                </div>

                                                <div className="min-w-[100px] text-right">
                                                    <p className="bg-gradient-to-r from-violet-600 to-indigo-600 bg-clip-text text-xl font-bold text-transparent">
                                                        $
                                                        {(Number(cartItem.product.price) * cartItem.quantity).toLocaleString('es-AR', {
                                                            minimumFractionDigits: 2,
                                                        })}
                                                    </p>
                                                </div>

                                                <button
                                                    onClick={() => removeCartItem(cartItem.id)}
                                                    className="rounded-xl p-2 text-gray-400 transition-all hover:bg-red-50 hover:text-red-500"
                                                >
                                                    <Trash2 className="h-5 w-5" />
                                                </button>
                                            </div>

                                            {/* Mobile: Delete Button */}
                                            <button
                                                onClick={() => removeCartItem(cartItem.id)}
                                                className="self-end rounded-xl p-2 text-gray-400 transition-all hover:bg-red-50 hover:text-red-500 sm:hidden"
                                            >
                                                <Trash2 className="h-5 w-5" />
                                            </button>
                                        </div>
                                    </div>
                                ))}
                            </div>

                            {/* Order Summary */}
                            <div className="lg:col-span-1">
                                <div className="sticky top-24 rounded-2xl border border-gray-100 bg-white p-6 shadow-sm">
                                    <h2 className="mb-6 text-xl font-bold text-gray-900">Resumen del pedido</h2>

                                    <div className="mb-6 space-y-4">
                                        <div className="flex justify-between text-gray-600">
                                            <span>
                                                Subtotal ({cartCount} {cartCount === 1 ? 'producto' : 'productos'})
                                            </span>
                                            <span className="font-medium text-gray-900">
                                                ${total.toLocaleString('es-AR', { minimumFractionDigits: 2 })}
                                            </span>
                                        </div>
                                        <div className="flex justify-between text-gray-600">
                                            <span>Envio</span>
                                            <span className="font-medium text-green-600">Gratis</span>
                                        </div>
                                        <div className="border-t border-gray-200 pt-4">
                                            <div className="flex justify-between">
                                                <span className="text-lg font-bold text-gray-900">Total</span>
                                                <span className="bg-gradient-to-r from-violet-600 to-indigo-600 bg-clip-text text-2xl font-bold text-transparent">
                                                    ${total.toLocaleString('es-AR', { minimumFractionDigits: 2 })}
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    <div className="space-y-3">
                                        {hasUnavailable && (
                                            <p className="text-sm text-red-600">Quitá los artículos que ya no están a la venta para continuar.</p>
                                        )}
                                        <Link
                                            href="/checkout"
                                            className={hasUnavailable ? 'pointer-events-none block' : 'block'}
                                            aria-disabled={hasUnavailable}
                                            tabIndex={hasUnavailable ? -1 : undefined}
                                        >
                                            <Button
                                                className="w-full rounded-xl bg-gradient-to-r from-violet-600 to-indigo-600 py-6 text-lg font-semibold shadow-lg shadow-violet-200 hover:from-violet-700 hover:to-indigo-700"
                                                size="lg"
                                                disabled={hasUnavailable}
                                            >
                                                Proceder al pago
                                                <ArrowRight className="ml-2 h-5 w-5" />
                                            </Button>
                                        </Link>
                                        <Link href="/shop" className="block">
                                            <Button
                                                variant="outline"
                                                className="w-full rounded-xl border-gray-200 text-gray-700 hover:bg-gray-50"
                                                size="lg"
                                            >
                                                Continuar comprando
                                            </Button>
                                        </Link>
                                    </div>

                                    {/* Trust Badges */}
                                    <div className="mt-6 space-y-3 border-t border-gray-200 pt-6">
                                        <div className="flex items-center gap-3 text-sm text-gray-600">
                                            <Shield className="h-5 w-5 text-violet-600" />
                                            <span>Pago seguro con Mercado Pago</span>
                                        </div>
                                        <div className="flex items-center gap-3 text-sm text-gray-600">
                                            <Truck className="h-5 w-5 text-violet-600" />
                                            <span>Envio gratis en compras +$50.000</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    )}
                </div>
            </ShopLayout>
        </CartProvider>
    );
}
