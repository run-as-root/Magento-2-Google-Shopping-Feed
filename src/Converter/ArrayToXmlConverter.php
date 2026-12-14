<?php

declare(strict_types=1);

namespace RunAsRoot\GoogleShoppingFeed\Converter;

use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

class ArrayToXmlConverter
{
    private DateTime $dateTime;
    private StoreManagerInterface $storeManager;

    public function __construct(DateTime $dateTime, StoreManagerInterface $storeManager)
    {
        $this->dateTime = $dateTime;
        $this->storeManager = $storeManager;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    public function convert(array $rows): string
    {
        /** @var Store $store */
        $store = $this->storeManager->getStore();
        $name = $store->getName();
        $xml = <<<XML
<?xml version="1.0"?>
<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">
    <channel>
        {$this->element('title', $name)}
        {$this->element('link', $store->getBaseUrl())}
        {$this->element('description', __('Product feed for %1', $name))}
        <created_at>{$this->dateTime->gmtDate('Y-m-d H:i')}</created_at>
XML;

        foreach ($rows as $row) {
            $xml .= PHP_EOL . $this->getItem($row);
        }

        return $xml . PHP_EOL . '    </channel>' . PHP_EOL . '</rss>';
    }

    private function element(string $tag, mixed $value): string
    {
        // Split a literal CDATA terminator across two sections without changing the text.
        $text = str_replace(']]>', ']]]]><![CDATA[>', (string)$value);
        return "<$tag><![CDATA[$text]]></$tag>";
    }

    /**
     * @param array<string, mixed> $row
     */
    private function getItem(array $row): string
    {
        $fields = [
            $this->element('g:id', $row['sku']),
            $this->element('g:title', $row['name']),
            $this->element('g:description', $row['description']),
            $this->element('g:link', $row['url']),
            $this->element('g:image_link', $row['image_link']),
            $this->element('g:availability', $row['is_in_stock']),
            $this->element('g:product_type', $row['product_type']),
            $this->element('g:price', $row['price']),
            $this->getOptionalProductAttr($row, 'sale_price'),
            $this->element('g:mpn', $row['sku']),
            $this->getOptionalProductAttr($row, 'manufacturer', 'brand'),
            $this->element('g:item_group_id', $row['item_group_id']),
            $this->getOptionalProductAttr($row, 'ean', 'gtin'),
            $this->getOptionalProductAttr($row, 'color'),
            $this->getOptionalProductAttr($row, 'gender'),
            $this->getOptionalProductAttr($row, 'material'),
            $this->getOptionalProductAttr($row, 'size'),
            $this->getOptionalProductAttr($row, 'pattern'),
        ];

        foreach ($row['product_detail'] as $detail) {
            $fields[] = <<<XML
<g:product_detail>
                <g:section_name>General</g:section_name>
                {$this->element('g:attribute_name', $detail['attribute_label'])}
                {$this->element('g:attribute_value', $detail['attribute_value'])}
            </g:product_detail>
XML;
        }

        foreach ($row['shipping'] as $rate) {
            $fields[] = <<<XML
<g:shipping>
                {$this->element('g:country', $rate['country'])}
                {$this->getOptionalProductAttr($rate, 'region')}
                {$this->element('g:price', $rate['price'])}
            </g:shipping>
XML;
        }

        foreach ($row['additional_image_link'] as $link) {
            $fields[] = $this->element('g:additional_image_link', $link);
        }

        $content = implode(PHP_EOL . '            ', array_filter($fields));
        return <<<XML
        <item>
            $content
        </item>
XML;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function getOptionalProductAttr(array $row, string $attrKey, ?string $tagKey = null): string
    {
        if (empty($row[$attrKey])) {
            return '';
        }

        return $this->element('g:' . ($tagKey ?? $attrKey), $row[$attrKey]);
    }
}
