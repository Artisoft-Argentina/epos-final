import { Button } from '@/components/ui/button';
import { useCart } from '@/contexts/CartContext';
import { shopThemeStyle } from '@/lib/shop-theme';
import type { SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { Menu, ShoppingCart, User, X } from 'lucide-react';
import { useState } from 'react';

interface ShopLayoutProps {
    title: string;
    children: React.ReactNode;
    cartCount?: number;
}

export default function ShopLayout({ title, children, cartCount = 0 }: ShopLayoutProps) {
    const { cartCount: contextCartCount } = useCart();
    const displayCartCount = contextCartCount || cartCount;
    const { shop } = usePage<SharedData>().props;
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

    return (
        <>
            <Head title={title} />
            <div className="min-h-screen bg-gradient-to-b from-gray-50 to-white" style={shopThemeStyle(shop)}>
                {/* Top Bar */}
                <div className="bg-gradient-to-r from-violet-600 to-indigo-600 py-2 text-center text-sm font-medium text-white">
                    Envio gratis en compras mayores a $50.000
                </div>

                {/* Header */}
                <header className="sticky top-0 z-50 border-b border-gray-100 bg-white/80 shadow-sm backdrop-blur-lg">
                    <div className="container mx-auto px-4">
                        <div className="flex h-16 items-center justify-between md:h-20">
                            {/* Logo */}
                            <Link href="/shop" className="group flex items-center gap-2">
                                <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-violet-600 to-indigo-600 shadow-lg shadow-violet-200 transition-shadow group-hover:shadow-violet-300">
                                    <span className="text-lg font-bold text-white">T</span>
                                </div>
                                <span className="hidden bg-gradient-to-r from-violet-600 to-indigo-600 bg-clip-text text-xl font-bold text-transparent sm:block">
                                    TIENDA
                                </span>
                            </Link>

                            {/* Navigation Desktop */}
                            <nav className="hidden items-center gap-8 md:flex">
                                <Link
                                    href="/shop"
                                    className="group relative text-sm font-medium text-gray-600 transition-colors hover:text-violet-600"
                                >
                                    Productos
                                    <span className="absolute -bottom-1 left-0 h-0.5 w-0 bg-violet-600 transition-all duration-300 group-hover:w-full"></span>
                                </Link>
                            </nav>

                            {/* Actions */}
                            <div className="flex items-center gap-2 md:gap-4">
                                {/* Cart */}
                                <Link href="/cart" className="group relative rounded-full p-2 transition-colors hover:bg-gray-100">
                                    <ShoppingCart className="h-5 w-5 text-gray-700 transition-colors group-hover:text-violet-600 md:h-6 md:w-6" />
                                    {displayCartCount > 0 && (
                                        <span className="absolute -top-0.5 -right-0.5 flex h-5 w-5 animate-pulse items-center justify-center rounded-full bg-gradient-to-r from-violet-600 to-indigo-600 text-[10px] font-bold text-white shadow-lg">
                                            {displayCartCount}
                                        </span>
                                    )}
                                </Link>

                                {/* User */}
                                <Link href="/dashboard" className="hidden md:block">
                                    <Button variant="ghost" size="icon" className="rounded-full hover:bg-gray-100">
                                        <User className="h-5 w-5 text-gray-700 md:h-6 md:w-6" />
                                    </Button>
                                </Link>

                                {/* Mobile Menu Button */}
                                <button
                                    onClick={() => setMobileMenuOpen(!mobileMenuOpen)}
                                    className="rounded-full p-2 transition-colors hover:bg-gray-100 md:hidden"
                                >
                                    {mobileMenuOpen ? <X className="h-6 w-6 text-gray-700" /> : <Menu className="h-6 w-6 text-gray-700" />}
                                </button>
                            </div>
                        </div>

                        {/* Mobile Menu */}
                        {mobileMenuOpen && (
                            <div className="space-y-4 border-t border-gray-100 py-4 duration-200 animate-in slide-in-from-top md:hidden">
                                <Link
                                    href="/shop"
                                    className="block py-2 text-sm font-medium text-gray-600 hover:text-violet-600"
                                    onClick={() => setMobileMenuOpen(false)}
                                >
                                    Productos
                                </Link>
                                <Link
                                    href="/dashboard"
                                    className="block py-2 text-sm font-medium text-gray-600 hover:text-violet-600"
                                    onClick={() => setMobileMenuOpen(false)}
                                >
                                    Mi Cuenta
                                </Link>
                            </div>
                        )}
                    </div>
                </header>

                {/* Main Content */}
                <main className="min-h-[60vh]">{children}</main>

                {/* Footer */}
                <footer className="mt-20 bg-gradient-to-b from-gray-900 to-gray-950 text-white">
                    {/* Newsletter Section */}
                    <div className="border-b border-gray-800">
                        <div className="container mx-auto px-4 py-12">
                            <div className="mx-auto max-w-2xl text-center">
                                <h3 className="mb-3 text-2xl font-bold md:text-3xl">Suscribite a nuestro newsletter</h3>
                                <p className="mb-6 text-gray-400">Recibe ofertas exclusivas y novedades directo en tu email</p>
                                <div className="mx-auto flex max-w-md flex-col gap-3 sm:flex-row">
                                    <input
                                        type="email"
                                        placeholder="tu@email.com"
                                        className="flex-1 rounded-xl border border-gray-700 bg-gray-800 px-4 py-3 text-white placeholder-gray-500 transition-colors focus:border-violet-500 focus:outline-none"
                                    />
                                    <Button className="rounded-xl bg-gradient-to-r from-violet-600 to-indigo-600 px-6 py-3 font-medium text-white shadow-lg shadow-violet-500/25 hover:from-violet-700 hover:to-indigo-700">
                                        Suscribirse
                                    </Button>
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* Footer Content */}
                    <div className="container mx-auto px-4 py-12">
                        <div className="grid grid-cols-1 gap-8 md:grid-cols-4">
                            <div className="md:col-span-2">
                                <div className="mb-4 flex items-center gap-2">
                                    <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-violet-600 to-indigo-600">
                                        <span className="text-lg font-bold text-white">T</span>
                                    </div>
                                    <span className="text-xl font-bold">TIENDA</span>
                                </div>
                                <p className="max-w-sm text-gray-400">
                                    Tu tienda online de confianza. Calidad, variedad y los mejores precios para vos.
                                </p>
                            </div>
                            <div>
                                <h3 className="mb-4 text-lg font-semibold">Enlaces</h3>
                                <ul className="space-y-3 text-gray-400">
                                    <li>
                                        <Link href="/shop" className="transition-colors hover:text-violet-400">
                                            Productos
                                        </Link>
                                    </li>
                                    <li>
                                        <Link href="/cart" className="transition-colors hover:text-violet-400">
                                            Carrito
                                        </Link>
                                    </li>
                                    <li>
                                        <Link href="/dashboard" className="transition-colors hover:text-violet-400">
                                            Mi Cuenta
                                        </Link>
                                    </li>
                                </ul>
                            </div>
                            <div>
                                <h3 className="mb-4 text-lg font-semibold">Contacto</h3>
                                <ul className="space-y-3 text-gray-400">
                                    <li>info@tienda.com</li>
                                    <li>+54 11 1234-5678</li>
                                    <li>Lun - Vie: 9:00 - 18:00</li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    {/* Copyright */}
                    <div className="border-t border-gray-800">
                        <div className="container mx-auto px-4 py-6">
                            <div className="flex flex-col items-center justify-between gap-4 text-sm text-gray-500 md:flex-row">
                                <p>&copy; {new Date().getFullYear()} TIENDA. Todos los derechos reservados.</p>
                                <div className="flex items-center gap-4">
                                    <span>Pagos seguros con</span>
                                    <span className="font-semibold text-sky-400">Mercado Pago</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </footer>
            </div>
        </>
    );
}
