<?php

/**
 * основная логика
 */

namespace app\services;

use app\exceptions\CartException;
use app\models\CartRequest;
use app\models\dto\CartLine;
use DateTimeImmutable;
use DateTimeZone;

class CartCalculator
{
    private array $catalog;
    private CatalogRepository $repo;
    private DateTimeImmutable $now;
    private DateTimeZone $tz;

    public function __construct(CatalogRepository $repo, ?DateTimeImmutable $now = null)
    {
        $this->repo = $repo;
        $this->catalog = $repo->data();
        $this->tz = new DateTimeZone($this->catalog['timezone'] ?? 'Europe/Moscow');
        $this->now = ($now ?? new DateTimeImmutable('now'))->setTimezone($this->tz);
    }

    public function calculate(CartRequest $req): array
    {
        $lines = [];
        $subtotal = 0;           // сумма до промокода, но после скидок категории/пользователя
        $grossTotal = 0;         // исходная сумма без скидок

        // активные акции по категориям
        $activePromotions = $this->activePromotionsByCategory();

        // строки корзины
        foreach ($req->items as $item) {
            $product = $this->repo->product($item['product_id']);
            $qty = $item['qty'];
            $price = (int)$product['price'];

            // скидка по акции: берём максимальную действующую по всем категориям товара (скидки не суммируются)
            [$promoPercent, $promoId] = $this->bestPromotionForProduct($product, $activePromotions);

            $unitDiscount = 0;
            
            // скидка пользователя 5% (на остаток) — считаем от исходной цены и не суммируем с акцией
            // поскольку скидки не суммируются, то берём max(акция, пользовательская).
            $userPercent = $req->registered ? (int)$this->catalog['user_discount_percent'] : 0;
            $maxPercent = max($promoPercent, $userPercent);
            
            //скидка на единицу товара
            $unitDiscount = intdiv($price * $maxPercent, 100);
            
            //id примененной акции
            $appliedPromotionId = $promoPercent >= $userPercent ? $promoId : null;

            //финальная стоимость товара после скидки
            $afterDiscount = $price - $unitDiscount;

            $line = new CartLine();
            $line->productId = $item['product_id'];
            $line->name = $product['name'];
            $line->qty = $qty;
            $line->price = $price;
            $line->unitDiscount = $unitDiscount;
            $line->promoDiscount = 0;
            $line->finalUnitPrice = $afterDiscount;
            
            //окончательная стоимость с учетом скидки на одну единицу и количества единиц одного товара
            $line->total = $afterDiscount * $qty;
            
            $line->legalEntity = $product['legal_entity'] ?? null;
            $line->appliedPromotionId = $appliedPromotionId;

            $lines[] = $line;
            $subtotal += $line->total;
            $grossTotal += $price * $qty;
        }

        //Промокод
        $promoInfo = null;
        if ($req->promoCode !== null) {
            $promoInfo = $this->resolvePromoCode($req->promoCode, $subtotal);
            if ($promoInfo['percent'] > 0) {
                $this->applyPromoToLines($lines, $promoInfo['percent']);
                $subtotal = array_sum(array_map(fn(CartLine $l) => $l->total, $lines));
            }
        }

        //Подарок
        $gift = $this->resolveGift($subtotal);

        //Доставка
        $deliveryCost = $this->resolveDelivery($req->delivery, $subtotal);

        //Разбивка по юрлицам
        $payments = $this->splitByLegalEntity($lines);

        
        // Итог = товары + доставка
        $grandTotal = $subtotal + $deliveryCost;

        return [
            'currency'       => 'RUB',
            'calculated_at'  => $this->now->format(DATE_ATOM),
            'lines'          => array_map(fn(CartLine $l) => $l->toArray(), $lines),
            'gross_total'    => $grossTotal,
            'subtotal'       => $subtotal,        // после скидок и промокода
            'discount_total' => $grossTotal - $subtotal,
            'promo_code'     => $promoInfo,
            'gift'           => $gift,
            'delivery'       => [
                'type' => $req->delivery,
                'cost' => $deliveryCost,
            ],
            'total'          => $grandTotal,
            'payments'       => $payments,
        ];
    }

    /** Возвращает [percent, promoId] лучшей активной акции для товара */
    private function bestPromotionForProduct(array $product, array $activePromotions): array
    {
        $bestPercent = 0;
        $bestId = null;
        foreach ($product['categories'] as $cat) {
            // проверяем саму категорию и всех предков
            foreach ($this->repo->categoryChain($cat) as $ancestor) {
                if ($this->repo->isCategoryHidden($ancestor)) {
                    continue; // скрытая категория — акция не действует
                }
                if (!isset($activePromotions[$ancestor])) {
                    continue;
                }
                foreach ($activePromotions[$ancestor] as $promo) {
                    if ($promo['percent'] > $bestPercent) {
                        $bestPercent = $promo['percent'];
                        $bestId = $promo['id'];
                    }
                }
            }
        }
        return [$bestPercent, $bestId];
    }

    /** 
     * Активные акции, сгруппированные по категории 
     */
    private function activePromotionsByCategory(): array
    {
        $result = [];
        $today = $this->now->format('Y-m-d');
        foreach ($this->catalog['promotions'] ?? [] as $promo) {
            if ($today < $promo['date_from'] || $today > $promo['date_to']) {
                continue;
            }
            $result[$promo['category']][] = $promo;
        }
        return $result;
    }

    /**
     * применение промокода
     * @param string $code
     * @param int $subtotal
     * @return array
     * @throws CartException
     */
    private function resolvePromoCode(string $code, int $subtotal): array
    {
        $codes = $this->catalog['promo_codes'] ?? [];
        if (!isset($codes[$code])) {
            throw new CartException('Promo code not found', ['code' => $code]);
        }
        $promo = $codes[$code];
        $today = $this->now->format('Y-m-d');
        //проверяем действует ли промокод 
        if ($today < $promo['date_from'] || $today > $promo['date_to']) {
            throw new CartException('Promo code expired', ['code' => $code]);
        }
        $minTotal = (int)($promo['min_total'] ?? 0);
        if ($subtotal < $minTotal) {
            throw new CartException('Minimum order amount not reached for promo code', [
                'code' => $code,
                'min_total' => $minTotal,
                'subtotal' => $subtotal,
            ]);
        }
        return [
            'code' => $code,
            'percent' => (int)$promo['percent'],
            'applied_amount' => 0, // заполним ниже
        ];
    }

    /** Применяем процент промокода к каждой строке, округляя вниз */
    private function applyPromoToLines(array &$lines, int $percent): void
    {
        foreach ($lines as $line) {
            $linePromo = intdiv($line->finalUnitPrice * $percent, 100);
            $line->promoDiscount = $linePromo;
            $line->finalUnitPrice -= $linePromo;
            $line->total = $line->finalUnitPrice * $line->qty;
        }
    }

    private function resolveGift(int $subtotal): ?array
    {
        $gifts = $this->catalog['gifts'] ?? [];
        // сортируем массив подарков по убыванию достигнутого порога по цене (min_total)
        usort($gifts, fn($a, $b) => $b['min_total'] <=> $a['min_total']);
        foreach ($gifts as $g) {
            if ($subtotal >= $g['min_total']) {
                $product = $this->catalog['products'][$g['product_id']] ?? null;
                return [
                    'product_id' => $g['product_id'],
                    'name' => $product['name'] ?? null,
                    'qty' => $g['qty'] ?? 1,
                    'min_total' => $g['min_total'],
                ];
            }
        }
        return null;
    }

    private function resolveDelivery(string $type, int $subtotal): int
    {
        $cfg = $this->catalog['delivery'];
        if ($type === 'express') {
            // экспресс никогда не бесплатный
            return (int)$cfg['express_cost'];
        }
        if ($subtotal >= (int)$cfg['free_from']) {
            return 0;
        }
        return (int)$cfg['standard_cost'];
    }

    /** Разбивка суммы по юрлицам.*/
    private function splitByLegalEntity(array $lines): array
    {
        $leTotals = [];
        $subtotal = 0;
        foreach ($lines as $line) {
            $le = $line->legalEntity ?? 'UNKNOWN';
            $leTotals[$le] = ($leTotals[$le] ?? 0) + $line->total;
            $subtotal += $line->total;
        }
        // доставка не делится на платежи — сумма платежей = товары.
        return $leTotals;
    }
}