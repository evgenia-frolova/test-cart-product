<?php
namespace app\models\dto;

class CartLine
{
    public string $productId;
    public string $name;
    public int $qty;            //количество товара в корзине
    public int $price;          // исходная цена
    public int $unitDiscount;   // скидка на единицу (категория/пользователь)
    public int $promoDiscount;  // доля промокода на единицу
    public int $finalUnitPrice;
    public int $total;          // итог по строке (finalUnitPrice * qty)
    public ?string $legalEntity;
    public ?string $appliedPromotionId = null;

    public function toArray(): array
    {
        return [
            'product_id'       => $this->productId,
            'name'             => $this->name,
            'qty'              => $this->qty,
            'price'            => $this->price,
            'discount'         => $this->unitDiscount * $this->qty,
            'promo_discount'   => $this->promoDiscount * $this->qty,
            'final_unit_price' => $this->finalUnitPrice,
            'total'            => $this->total,
            'legal_entity'     => $this->legalEntity,
            'promotion'        => $this->appliedPromotionId,
        ];
    }
}