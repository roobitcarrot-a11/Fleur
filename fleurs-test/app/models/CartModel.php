<?php

class CartModel
{
    private const MAX_QUANTITY = 99;

    public function add(int $productId, int $quantity): void
    {
        $cart = $this->sessionCart();
        $cart[$productId] = ($cart[$productId] ?? 0) + $quantity;
        $_SESSION['panier'] = $cart;
    }

    public function update(int $productId, int $quantity): void
    {
        $cart = $this->sessionCart();
        if (isset($cart[$productId])) {
            $cart[$productId] = $quantity;
            $_SESSION['panier'] = $cart;
        }
    }

    public function remove(int $productId): void
    {
        $cart = $this->sessionCart();
        unset($cart[$productId]);
        $_SESSION['panier'] = $cart;
    }

    public function clear(): void
    {
        $_SESSION['panier'] = [];
    }

    /**
     * @return array<int, int>
     */
    public function getItems(): array
    {
        return $this->sessionCart();
    }

    public function getQuantity(int $productId): int
    {
        return $this->sessionCart()[$productId] ?? 0;
    }

    /**
     * @return array<int, int>
     */
    private function sessionCart(): array
    {
        $cart = $_SESSION['panier'] ?? [];
        if (!is_array($cart)) {
            return [];
        }

        $validCart = [];
        foreach ($cart as $productId => $quantity) {
            $validId = filter_var((string) $productId, FILTER_VALIDATE_INT);
            if (
                $validId !== false
                && $validId > 0
                && is_int($quantity)
                && $quantity > 0
                && $quantity <= self::MAX_QUANTITY
            ) {
                $validCart[$validId] = $quantity;
            }
        }

        return $validCart;
    }
}