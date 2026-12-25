<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\Product;
use Illuminate\Http\Request;
use Inertia\Inertia;

class EcommerceController extends Controller
{
    public function index()
    {
        $products = Product::onSale()
            ->with(['category', 'brand', 'priceLists', 'images' => fn ($q) => $q->reorder()->orderByDesc('is_primary')->orderBy('sort_order')])
            ->paginate(12)
            ->through(fn (Product $product) => $product->exposeEcommercePrice());

        $cartCount = $this->getCartCount();

        return Inertia::render('ecommerce/index', compact('products', 'cartCount'));
    }

    public function show(Product $product)
    {
        abort_unless($product->isOnSale(), 404);

        $product->load(['category', 'brand', 'priceLists', 'images' => fn ($q) => $q->reorder()->orderByDesc('is_primary')->orderBy('sort_order')])
            ->exposeEcommercePrice();

        $related = Product::onSale()
            ->with(['priceLists', 'images' => fn ($q) => $q->reorder()->orderByDesc('is_primary')->orderBy('sort_order')])
            ->where('category_id', $product->category_id)
            ->where('id', '!=', $product->id)
            ->limit(4)
            ->get()
            ->each->exposeEcommercePrice();

        $cartCount = $this->getCartCount();

        return Inertia::render('ecommerce/show', compact('product', 'related', 'cartCount'));
    }

    public function addToCart(Request $request, Product $product)
    {
        abort_unless($product->isOnSale(), 404);

        $request->validate(['quantity' => 'required|integer|min:1']);

        $sessionId = session()->getId();
        $userId = auth()->id();

        $cart = Cart::where('product_id', $product->id)
            ->where(function ($q) use ($userId, $sessionId) {
                $userId ? $q->where('user_id', $userId) : $q->where('session_id', $sessionId);
            })
            ->first();

        if ($cart) {
            $cart->increment('quantity', $request->quantity);
        } else {
            Cart::create([
                'user_id' => $userId,
                'session_id' => $userId ? null : $sessionId,
                'product_id' => $product->id,
                'quantity' => $request->quantity,
            ]);
        }

        $cartCount = $this->getCartCount();

        return back()->with(['success' => 'Producto agregado al carrito', 'cartCount' => $cartCount]);
    }

    public function cart()
    {
        $sessionId = session()->getId();
        $userId = auth()->id();

        $cartItems = Cart::with(['product.images', 'product.priceLists'])
            ->where(function ($q) use ($userId, $sessionId) {
                $userId ? $q->where('user_id', $userId) : $q->where('session_id', $sessionId);
            })
            ->whereHas('product')
            ->get()
            ->each->resolveProductPrice()
            ->each(fn (Cart $item) => $item->setAttribute('available', $item->product->active && $item->product->published));

        return Inertia::render('ecommerce/cart', compact('cartItems'));
    }

    public function clearCart()
    {
        $sessionId = session()->getId();
        $userId = auth()->id();

        Cart::where(function ($q) use ($userId, $sessionId) {
            $userId ? $q->where('user_id', $userId) : $q->where('session_id', $sessionId);
        })->delete();

        return redirect()->route('cart.index')->with('success', 'Carrito vaciado');
    }

    public function updateCartItem(Request $request, Cart $cartItem)
    {
        $this->authorizeCartItem($cartItem);
        $request->validate(['quantity' => 'required|integer|min:1']);
        $cartItem->update(['quantity' => $request->quantity]);

        return back()->with('success', 'Cantidad actualizada');
    }

    public function removeCartItem(Cart $cartItem)
    {
        $this->authorizeCartItem($cartItem);
        $cartItem->delete();

        return back()->with('success', 'Producto eliminado del carrito');
    }

    private function getCartCount(): int
    {
        $sessionId = session()->getId();
        $userId = auth()->id();

        return Cart::where(function ($q) use ($userId, $sessionId) {
            $userId ? $q->where('user_id', $userId) : $q->where('session_id', $sessionId);
        })->whereHas('product')->sum('quantity');
    }

    private function authorizeCartItem(Cart $cartItem): void
    {
        $userId = auth()->id();
        $sessionId = session()->getId();

        if ($userId) {
            if ($cartItem->user_id !== $userId) {
                abort(403);
            }
        } else {
            if ($cartItem->session_id !== $sessionId) {
                abort(403);
            }
        }
    }
}
