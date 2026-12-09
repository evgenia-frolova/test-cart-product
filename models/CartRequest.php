<?php

/**
 * валидация входа
 */

namespace app\models;

use app\exceptions\CartException;

class CartRequest
{
    public bool $registered = false;
    public array $items = [];        
    public ?string $promoCode = null;
    public string $delivery = 'standard'; // standard|express

    public static function fromArray(array $input): self
    {
        $r = new self();
        $r->registered = (bool)($input['user']['registered'] ?? false);
        
        if (empty($input['items']) || !is_array($input['items'])) {
            throw new CartException('Cart is empty', ['field' => 'items']);
        }
        foreach ($input['items'] as $i => $item) {
            $pid = $item['product_id'] ?? null;
            $qty = $item['qty'] ?? null;
            if (!is_string($pid) || $pid === '') {
                throw new CartException("Item #{$i}: product_id required", ['index' => $i]);
            }
            if (!is_int($qty) || $qty < 1) {
                throw new CartException("Item #{$i}: qty must be positive integer", ['index' => $i]);
            }
            $r->items[] = ['product_id' => $pid, 'qty' => $qty];
        }

        if (isset($input['promo_code'])) {
            if (!is_string($input['promo_code']) || $input['promo_code'] === '') {
                throw new CartException('promo_code must be non-empty string');
            }
            $r->promoCode = $input['promo_code'];
        }

        $delivery = $input['delivery'] ?? 'standard';
        if (!in_array($delivery, ['standard', 'express'], true)) {
            throw new CartException('delivery must be standard or express');
        }
        $r->delivery = $delivery;

        return $r;
    }
}