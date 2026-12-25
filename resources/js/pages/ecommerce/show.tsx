import { Button } from '@/components/ui/button';
import { CartProvider } from '@/contexts/CartContext';
import ShopLayout from '@/layouts/shop-layout';
import { Head, Link, router } from '@inertiajs/react';
import { Check, ChevronLeft, Minus, Plus, RotateCcw, Shield, ShoppingCart, Sparkles, Truck } from 'lucide-react';
import { useState } from 'react';

interface Articulo {
    id: string;
    name: string;
    description?: string;
    price: number;
    stock?: { quantity: number } | number;
    category?: { id: string; name: string } | null;
    brand?: { id: string; name: string } | null;
    images?: Array<{
        id: string;
        path: string;
        url?: string;
    }>;
}

interface Props {
    articulo: Articulo;
    relacionados: Articulo[];
    cartCount: number;
}

function ProductShowContent({ articulo, relacionados, cartCount }: Props) {
    const [quantity, setQuantity] = useState(1);
    const [selectedImage, setSelectedImage] = useState(0);
    const [isAdding, setIsAdding] = useState(false);
    const [addedToCart, setAddedToCart] = useState(false);

    const addToCart = () => {
        setIsAdding(true);
        router.post(
            `/cart/${articulo.id}`,
            {
                quantity: quantity,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setAddedToCart(true);
                    setTimeout(() => {
                        window.location.reload();
                    }, 500);
                },
                onError: (errors) => {
                    console.error('Error al agregar al carrito:', errors);
                    setIsAdding(false);
                },
            },
        );
    };

    const images = articulo.images && articulo.images.length > 0 ? articulo.images : [{ id: 0, path: '', url: '' }];

    return (
        <ShopLayout title={articulo.name} cartCount={cartCount}>
            <Head title={articulo.name} />

            <div className="container mx-auto px-4 py-8">
                {/* Breadcrumb */}
                <div className="mb-8">
                    <Link href="/shop" className="group inline-flex items-center gap-2 text-sm text-gray-500 transition-colors hover:text-violet-600">
                        <ChevronLeft className="h-4 w-4 transition-transform group-hover:-translate-x-1" />
                        <span>Volver a la tienda</span>
                    </Link>
                </div>

                <div className="grid grid-cols-1 gap-8 lg:grid-cols-2 lg:gap-16">
                    {/* Image Gallery */}
                    <div className="space-y-4">
                        {/* Main Image */}
                        <div className="relative aspect-square overflow-hidden rounded-3xl bg-gradient-to-br from-gray-100 to-gray-50 shadow-lg">
                            {images[selectedImage]?.url ? (
                                <img src={images[selectedImage].url} alt={articulo.name} className="h-full w-full object-cover" />
                            ) : (
                                <div className="absolute inset-0 flex items-center justify-center">
                                    <div className="text-center">
                                        <div className="mx-auto mb-3 flex h-20 w-20 items-center justify-center rounded-full bg-gray-200">
                                            <Sparkles className="h-10 w-10 text-gray-400" />
                                        </div>
                                        <span className="text-gray-400">Sin imagen</span>
                                    </div>
                                </div>
                            )}
                        </div>

                        {/* Thumbnails */}
                        {images.length > 1 && (
                            <div className="flex gap-3 overflow-x-auto pb-2">
                                {images.map((img, index) => (
                                    <button
                                        key={img.id}
                                        onClick={() => setSelectedImage(index)}
                                        className={`h-20 w-20 flex-shrink-0 overflow-hidden rounded-xl transition-all duration-200 ${
                                            selectedImage === index
                                                ? 'shadow-lg ring-2 ring-violet-600 ring-offset-2'
                                                : 'opacity-70 hover:opacity-100'
                                        }`}
                                    >
                                        {img.url ? (
                                            <img src={img.url} alt="" className="h-full w-full object-cover" />
                                        ) : (
                                            <div className="h-full w-full bg-gray-200" />
                                        )}
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* Product Info */}
                    <div className="space-y-6">
                        {/* Category Badge */}
                        {articulo.category && (
                            <span className="inline-flex items-center rounded-full bg-violet-100 px-3 py-1 text-xs font-medium text-violet-700">
                                {articulo.category.name}
                            </span>
                        )}

                        {/* Title */}
                        <h1 className="text-3xl font-bold text-gray-900 md:text-4xl">{articulo.name}</h1>

                        {/* Brand */}
                        {articulo.brand && (
                            <p className="text-gray-500">
                                por <span className="font-medium text-gray-700">{articulo.brand.name}</span>
                            </p>
                        )}

                        {/* Price */}
                        <div className="flex items-baseline gap-3">
                            <span className="bg-gradient-to-r from-violet-600 to-indigo-600 bg-clip-text text-4xl font-bold text-transparent">
                                ${Number(articulo.price).toLocaleString('es-AR', { minimumFractionDigits: 2 })}
                            </span>
                        </div>

                        {/* Description */}
                        {articulo.description && (
                            <div className="prose prose-gray max-w-none">
                                <p className="leading-relaxed text-gray-600">{articulo.description}</p>
                            </div>
                        )}

                        {/* Divider */}
                        <div className="border-t border-gray-200 pt-6">
                            {/* Quantity Selector */}
                            <div className="mb-6 flex items-center gap-4">
                                <span className="text-sm font-medium text-gray-700">Cantidad:</span>
                                <div className="flex items-center rounded-xl bg-gray-100 p-1">
                                    <button
                                        onClick={() => setQuantity(Math.max(1, quantity - 1))}
                                        className="flex h-10 w-10 items-center justify-center rounded-lg transition-all hover:bg-white hover:shadow-sm disabled:opacity-50"
                                        disabled={quantity <= 1}
                                    >
                                        <Minus className="h-4 w-4 text-gray-600" />
                                    </button>
                                    <span className="min-w-[3rem] px-4 py-2 text-center font-semibold text-gray-900">{quantity}</span>
                                    <button
                                        onClick={() => setQuantity(quantity + 1)}
                                        className="flex h-10 w-10 items-center justify-center rounded-lg transition-all hover:bg-white hover:shadow-sm"
                                    >
                                        <Plus className="h-4 w-4 text-gray-600" />
                                    </button>
                                </div>
                            </div>

                            {/* Add to Cart Button */}
                            <Button
                                size="lg"
                                className={`w-full rounded-xl py-6 text-lg font-semibold transition-all duration-300 ${
                                    addedToCart
                                        ? 'bg-green-500 hover:bg-green-600'
                                        : 'bg-gradient-to-r from-violet-600 to-indigo-600 shadow-lg shadow-violet-200 hover:from-violet-700 hover:to-indigo-700 hover:shadow-xl hover:shadow-violet-300'
                                }`}
                                onClick={addToCart}
                                disabled={isAdding}
                            >
                                {addedToCart ? (
                                    <>
                                        <Check className="mr-2 h-5 w-5" />
                                        Agregado al carrito
                                    </>
                                ) : isAdding ? (
                                    <>
                                        <div className="mr-2 h-5 w-5 animate-spin rounded-full border-2 border-white border-t-transparent" />
                                        Agregando...
                                    </>
                                ) : (
                                    <>
                                        <ShoppingCart className="mr-2 h-5 w-5" />
                                        Agregar al carrito
                                    </>
                                )}
                            </Button>

                            {/* Go to Cart Link */}
                            <Link href="/cart" className="mt-3 block">
                                <Button variant="outline" size="lg" className="w-full rounded-xl border-gray-200 py-6 text-gray-700 hover:bg-gray-50">
                                    Ver carrito
                                </Button>
                            </Link>
                        </div>

                        {/* Features */}
                        <div className="grid grid-cols-1 gap-4 border-t border-gray-200 pt-6 sm:grid-cols-3">
                            <div className="flex items-center gap-3 rounded-xl bg-gray-50 p-3">
                                <div className="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-violet-100">
                                    <Truck className="h-5 w-5 text-violet-600" />
                                </div>
                                <div>
                                    <p className="text-sm font-medium text-gray-900">Envio gratis</p>
                                    <p className="text-xs text-gray-500">+$50.000</p>
                                </div>
                            </div>
                            <div className="flex items-center gap-3 rounded-xl bg-gray-50 p-3">
                                <div className="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-violet-100">
                                    <Shield className="h-5 w-5 text-violet-600" />
                                </div>
                                <div>
                                    <p className="text-sm font-medium text-gray-900">Pago seguro</p>
                                    <p className="text-xs text-gray-500">Mercado Pago</p>
                                </div>
                            </div>
                            <div className="flex items-center gap-3 rounded-xl bg-gray-50 p-3">
                                <div className="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-violet-100">
                                    <RotateCcw className="h-5 w-5 text-violet-600" />
                                </div>
                                <div>
                                    <p className="text-sm font-medium text-gray-900">Devoluciones</p>
                                    <p className="text-xs text-gray-500">30 dias</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Related Products */}
                {relacionados.length > 0 && (
                    <div className="mt-20">
                        <div className="mb-8 flex items-center justify-between">
                            <h2 className="text-2xl font-bold text-gray-900 md:text-3xl">Productos relacionados</h2>
                            <Link href="/shop" className="flex items-center gap-1 text-sm font-medium text-violet-600 hover:text-violet-700">
                                Ver todos
                                <ChevronLeft className="h-4 w-4 rotate-180" />
                            </Link>
                        </div>
                        <div className="grid grid-cols-2 gap-4 md:grid-cols-4 md:gap-6">
                            {relacionados.map((prod) => (
                                <Link key={prod.id} href={`/shop/${prod.id}`} className="group">
                                    <div className="relative mb-4 aspect-square overflow-hidden rounded-2xl bg-gradient-to-br from-gray-100 to-gray-50 shadow-sm transition-all duration-500 group-hover:shadow-xl">
                                        {prod.images && prod.images.length > 0 && prod.images[0].url ? (
                                            <img
                                                src={prod.images[0].url}
                                                alt={prod.name}
                                                className="h-full w-full object-cover transition-transform duration-700 group-hover:scale-110"
                                            />
                                        ) : (
                                            <div className="absolute inset-0 flex items-center justify-center">
                                                <Sparkles className="h-8 w-8 text-gray-400" />
                                            </div>
                                        )}
                                    </div>
                                    <h3 className="mb-1 line-clamp-2 font-semibold text-gray-900 transition-colors group-hover:text-violet-600">
                                        {prod.name}
                                    </h3>
                                    <p className="bg-gradient-to-r from-violet-600 to-indigo-600 bg-clip-text text-lg font-bold text-transparent">
                                        ${Number(prod.price).toLocaleString('es-AR', { minimumFractionDigits: 2 })}
                                    </p>
                                </Link>
                            ))}
                        </div>
                    </div>
                )}
            </div>
        </ShopLayout>
    );
}

export default function ProductShow(props: Props) {
    return (
        <CartProvider initialCartCount={props.cartCount}>
            <ProductShowContent {...props} />
        </CartProvider>
    );
}
