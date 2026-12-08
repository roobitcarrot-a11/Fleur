<?php

class CartModel
{
    protected array $items = [];

    public function __construct(array $items = [])
    {
        $this->items = $items;
    }

    public function add(int $productId, string $productName, float $unitPrice, int $quantity): void
    {
        $key = (string) $productId;
        $this->items[$key] = ($this->items[$key] ?? 0) + $quantity;
    }

    public function update(int $productId, int $quantity): void
    {
        $key = (string) $productId;
        if (isset($this->items[$key])) {
            $this->items[$key] = $quantity;
        }
    }

    public function remove(int $productId): void
    {
        $key = (string) $productId;
        unset($this->items[$key]);
    }

    public function clear(): void
    {
        $this->items = [];
    }

    public function getItems(): array
    {
        return $this->items;
    }

    public function getQuantity(int $productId): int
    {
        return $this->items[(string) $productId] ?? 0;
    }

    public function getTotalQuantity(): int
    {
        $total = 0;
        foreach ($this->items as $quantity) {
            if (is_int($quantity) && $quantity > 0) {
                $total += $quantity;
            }
        }
        return $total;
    }

    public function getTotalPrice(float $unitPrice): float
    {
        return round($unitPrice * $this->getTotalQuantity(), 2);
    }

    public function hasProduct(int $productId): bool
    {
        return isset($this->items[(string) $productId]) && $this->items[(string) $productId] > 0;
    }

    public function isValidQuantity(int $quantity): bool
    {
        return is_int($quantity) && $quantity > 0 && $quantity <= 99;
    }
}