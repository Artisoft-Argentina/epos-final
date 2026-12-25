import { Button } from '@/components/ui/button';
import { CartProvider } from '@/contexts/CartContext';
import ShopLayout from '@/layouts/shop-layout';
import type { PaginationLink } from '@/types';
import { Link, router } from '@inertiajs/react';
import { ArrowRight, ShoppingCart, Sparkles, Star } from 'lucide-react';
import { useState } from 'react';

interface Articulo {
    id: string;
    name: string;
    price: number;
    category?: { id: string; name: string } | null;
    brand?: { id: string; name: string } | null;
    images?: Array<{
        id: string;
        path: string;
        url?: string;
    }>;
}

interface Props {
    articulos: {
        data: Articulo[];
        links: PaginationLink[];
        current_page: number;
        last_page: number;
    };
    cartCount: number;
}

function ProductCard({ articulo, onAddToCart }: { articulo: Articulo; onAddToCart: (id: string) => void }) {
    const [isHovered, setIsHovered] = useState(false);
    const [isAdding, setIsAdding] = useState(false);

    const handleAddToCart = (e: React.MouseEvent) => {
        e.preventDefault();
        e.stopPropagation();
        setIsAdding(true);
        onAddToCart(articulo.id);
    };

    return (
        <div className="group relative" onMouseEnter={() => setIsHovered(true)} onMouseLeave={() => setIsHovered(false)}>
            <Link href={`/shop/${articulo.id}`} className="block">
                {/* Image Container */}
                <div className="relative mb-4 aspect-square overflow-hidden rounded-2xl bg-gradient-to-br from-gray-100 to-gray-50 shadow-sm transition-all duration-500 group-hover:shadow-xl">
                    {articulo.images && articulo.images.length > 0 ? (
                        <img
                            src={articulo.images[0].url || `/storage/${articulo.images[0].path}`}
                            alt={articulo.name}
                            className="h-full w-full object-cover transition-transform duration-700 ease-out group-hover:scale-110"
                        />
                    ) : (
                        <div className="absolute inset-0 flex items-center justify-center">
                            <div className="text-center">
                                <div className="mx-auto mb-2 flex h-16 w-16 items-center justify-center rounded-full bg-gray-200">
                                    <Sparkles className="h-8 w-8 text-gray-400" />
                                </div>
                                <span className="text-sm text-gray-400">Sin imagen</span>
                            </div>
                        </div>
                    )}

                    {/* Overlay on hover */}
                    <div
                        className={`absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent transition-opacity duration-300 ${isHovered ? 'opacity-100' : 'opacity-0'}`}
                    />

                    {/* Quick add button */}
                    <button
                        onClick={handleAddToCart}
                        disabled={isAdding}
                        className={`absolute right-4 bottom-4 left-4 flex transform items-center justify-center gap-2 rounded-xl bg-white px-4 py-3 font-medium text-gray-900 shadow-lg transition-all duration-300 hover:bg-violet-600 hover:text-white ${isHovered ? 'translate-y-0 opacity-100' : 'translate-y-4 opacity-0'}`}
                    >
                        <ShoppingCart className="h-4 w-4" />
                        {isAdding ? 'Agregando...' : 'Agregar al carrito'}
                    </button>

                    {/* Category badge */}
                    {articulo.category && (
                        <span className="absolute top-3 left-3 rounded-full bg-white/90 px-3 py-1.5 text-xs font-medium text-gray-700 shadow-sm backdrop-blur-sm">
                            {articulo.category.name}
                        </span>
                    )}
                </div>

                {/* Product Info */}
                <div className="space-y-2 px-1">
                    <h3 className="line-clamp-2 font-semibold text-gray-900 transition-colors group-hover:text-violet-600">{articulo.name}</h3>
                    {articulo.brand && <p className="text-xs tracking-wide text-gray-500 uppercase">{articulo.brand.name}</p>}
                    <div className="flex items-center justify-between pt-1">
                        <span className="bg-gradient-to-r from-violet-600 to-indigo-600 bg-clip-text text-xl font-bold text-transparent">
                            ${Number(articulo.price).toLocaleString('es-AR', { minimumFractionDigits: 2 })}
                        </span>
                    </div>
                </div>
            </Link>
        </div>
    );
}

function EcommerceIndexContent({ articulos, cartCount }: Props) {
    const addToCart = (articuloId: string) => {
        router.post(
            `/cart/${articuloId}`,
            {
                quantity: 1,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    window.location.reload();
                },
                onError: (errors) => {
                    console.error('Error al agregar al carrito:', errors);
                },
            },
        );
    };

    return (
        <ShopLayout title="Tienda Online" cartCount={cartCount}>
            {/* Hero Section */}
            <section className="relative overflow-hidden">
                {/* Background */}
                <div className="absolute inset-0 bg-gradient-to-br from-violet-600 via-indigo-600 to-purple-700" />

                {/* Decorative elements */}
                <div className="absolute top-20 left-10 h-72 w-72 rounded-full bg-white/10 blur-3xl" />
                <div className="absolute right-10 bottom-10 h-96 w-96 rounded-full bg-purple-500/20 blur-3xl" />

                <div className="relative z-10 container mx-auto px-4 py-16 md:py-24">
                    <div className="mx-auto max-w-3xl text-center">
                        <div className="mb-6 inline-flex items-center gap-2 rounded-full bg-white/20 px-4 py-2 backdrop-blur-sm">
                            <Sparkles className="h-4 w-4 text-yellow-300" />
                            <span className="text-sm font-medium text-white/90">Nueva Coleccion 2026</span>
                        </div>

                        <h1 className="mb-6 text-4xl leading-tight font-bold text-white md:text-6xl lg:text-7xl">
                            Descubri lo
                            <span className="block bg-gradient-to-r from-yellow-200 to-pink-200 bg-clip-text text-transparent">mejor para vos</span>
                        </h1>

                        <p className="mx-auto mb-8 max-w-xl text-lg text-white/80 md:text-xl">
                            Explora nuestra coleccion de productos seleccionados con la mejor calidad y precios increibles
                        </p>

                        <div className="flex flex-col items-center justify-center gap-4 sm:flex-row">
                            <Button
                                size="lg"
                                className="rounded-full bg-white px-8 py-6 text-lg font-semibold text-violet-600 shadow-xl shadow-black/20 transition-all duration-300 hover:scale-105 hover:bg-gray-100 hover:shadow-2xl"
                                onClick={() => document.getElementById('productos')?.scrollIntoView({ behavior: 'smooth' })}
                            >
                                Ver Productos
                                <ArrowRight className="ml-2 h-5 w-5" />
                            </Button>
                        </div>

                        {/* Trust badges */}
                        <div className="mt-12 flex flex-wrap items-center justify-center gap-6 text-sm text-white/70">
                            <div className="flex items-center gap-2">
                                <div className="flex h-8 w-8 items-center justify-center rounded-full bg-white/20">
                                    <Star className="h-4 w-4 fill-yellow-300 text-yellow-300" />
                                </div>
                                <span>+1000 clientes felices</span>
                            </div>
                            <div className="flex items-center gap-2">
                                <div className="flex h-8 w-8 items-center justify-center rounded-full bg-white/20">
                                    <ShoppingCart className="h-4 w-4 text-white" />
                                </div>
                                <span>Envio gratis +$50k</span>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Wave separator */}
                <div className="absolute right-0 bottom-0 left-0">
                    <svg viewBox="0 0 1440 120" fill="none" xmlns="http://www.w3.org/2000/svg" className="w-full">
                        <path
                            d="M0 120L60 105C120 90 240 60 360 45C480 30 600 30 720 37.5C840 45 960 60 1080 67.5C1200 75 1320 75 1380 75L1440 75V120H1380C1320 120 1200 120 1080 120C960 120 840 120 720 120C600 120 480 120 360 120C240 120 120 120 60 120H0Z"
                            fill="rgb(249 250 251)"
                        />
                    </svg>
                </div>
            </section>

            {/* Products Section */}
            <section id="productos" className="container mx-auto px-4 py-12 md:py-16">
                {/* Section Header */}
                <div className="mb-10 flex flex-col items-start justify-between gap-4 md:flex-row md:items-center">
                    <div>
                        <h2 className="mb-2 text-3xl font-bold text-gray-900 md:text-4xl">Nuestros Productos</h2>
                        <p className="text-gray-500">{articulos.data.length} productos disponibles</p>
                    </div>
                </div>

                {/* Products Grid */}
                <div className="grid grid-cols-2 gap-4 md:grid-cols-3 md:gap-6 lg:grid-cols-4 lg:gap-8">
                    {articulos.data.map((articulo) => (
                        <ProductCard key={articulo.id} articulo={articulo} onAddToCart={addToCart} />
                    ))}
                </div>

                {/* Empty State */}
                {articulos.data.length === 0 && (
                    <div className="py-16 text-center">
                        <div className="mx-auto mb-6 flex h-24 w-24 items-center justify-center rounded-full bg-gray-100">
                            <ShoppingCart className="h-12 w-12 text-gray-400" />
                        </div>
                        <h3 className="mb-2 text-xl font-semibold text-gray-900">No hay productos disponibles</h3>
                        <p className="text-gray-500">Vuelve pronto para ver nuestras novedades</p>
                    </div>
                )}

                {/* Pagination */}
                {articulos.last_page > 1 && (
                    <div className="mt-12 flex justify-center">
                        <div className="flex items-center gap-2">
                            {articulos.links.map((link, index) =>
                                link.url ? (
                                    <Link
                                        key={index}
                                        href={link.url}
                                        className={`rounded-xl px-4 py-2 text-sm font-medium transition-all duration-200 ${
                                            link.active
                                                ? 'bg-gradient-to-r from-violet-600 to-indigo-600 text-white shadow-lg shadow-violet-200'
                                                : 'border border-gray-200 bg-white text-gray-700 hover:border-violet-300 hover:text-violet-600'
                                        }`}
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                    />
                                ) : (
                                    <span
                                        key={index}
                                        className="cursor-not-allowed rounded-xl bg-gray-100 px-4 py-2 text-sm text-gray-400"
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                    />
                                ),
                            )}
                        </div>
                    </div>
                )}
            </section>

            {/* Features Section */}
            <section className="bg-gradient-to-b from-gray-50 to-white py-16">
                <div className="container mx-auto px-4">
                    <div className="grid grid-cols-1 gap-8 md:grid-cols-3">
                        <div className="p-6 text-center">
                            <div className="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-2xl bg-gradient-to-br from-violet-100 to-indigo-100">
                                <svg className="h-8 w-8 text-violet-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        strokeWidth={2}
                                        d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"
                                    />
                                </svg>
                            </div>
                            <h3 className="mb-2 text-lg font-semibold text-gray-900">Envio Rapido</h3>
                            <p className="text-gray-500">Recibe tu pedido en tiempo record</p>
                        </div>
                        <div className="p-6 text-center">
                            <div className="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-2xl bg-gradient-to-br from-violet-100 to-indigo-100">
                                <svg className="h-8 w-8 text-violet-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        strokeWidth={2}
                                        d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"
                                    />
                                </svg>
                            </div>
                            <h3 className="mb-2 text-lg font-semibold text-gray-900">Pago Seguro</h3>
                            <p className="text-gray-500">Tus datos protegidos con Mercado Pago</p>
                        </div>
                        <div className="p-6 text-center">
                            <div className="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-2xl bg-gradient-to-br from-violet-100 to-indigo-100">
                                <svg className="h-8 w-8 text-violet-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        strokeWidth={2}
                                        d="M18.364 5.636l-3.536 3.536m0 5.656l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192l-3.536 3.536M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-5 0a4 4 0 11-8 0 4 4 0 018 0z"
                                    />
                                </svg>
                            </div>
                            <h3 className="mb-2 text-lg font-semibold text-gray-900">Soporte 24/7</h3>
                            <p className="text-gray-500">Estamos aqui para ayudarte</p>
                        </div>
                    </div>
                </div>
            </section>
        </ShopLayout>
    );
}

export default function EcommerceIndex(props: Props) {
    return (
        <CartProvider initialCartCount={props.cartCount}>
            <EcommerceIndexContent {...props} />
        </CartProvider>
    );
}
