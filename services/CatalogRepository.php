<?php
namespace app\services;

use app\exceptions\CartException;

/**
 * репозиторий каталога
 */

class CatalogRepository
{
    private array $data;

    public function __construct(string $path)
    {
        if (!is_file($path)) {
            throw new CartException('Catalog file not found');
        }
        $json = file_get_contents($path);
        $data = json_decode($json, true);
        if (!is_array($data)) {
            throw new CartException('Invalid catalog JSON');
        }
        $this->data = $data;
    }

    public function data(): array
    {
        return $this->data;
    }

    public function product(string $id): array
    {
        if (!isset($this->data['products'][$id])) {
            throw new CartException("Unknown product: {$id}");
        }
        return $this->data['products'][$id];
    }

    /** 
     * Все предки категории (включая её саму) 
     */
    public function categoryChain(string $categoryId): array
    {
        $chain = [];
        $cursor = $categoryId;
        $guard = 0;
        while ($cursor !== null && $guard++ < 50) {
            if (!isset($this->data['categories'][$cursor])) {
                throw new CartException("Unknown category: {$cursor}");
            }
            $chain[] = $cursor;
            $cursor = $this->data['categories'][$cursor]['parent'] ?? null;
        }
        return $chain;
    }

    public function isCategoryHidden(string $categoryId): bool
    {
        return !empty($this->data['categories'][$categoryId]['hidden']);
    }
}