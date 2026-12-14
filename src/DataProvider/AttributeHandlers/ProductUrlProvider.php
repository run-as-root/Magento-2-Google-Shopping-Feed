<?php

declare(strict_types=1);

namespace RunAsRoot\GoogleShoppingFeed\DataProvider\AttributeHandlers;

use Magento\Catalog\Model\Product;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\Url;
use RunAsRoot\GoogleShoppingFeed\ConfigProvider\UrlSuffixProvider;
use RunAsRoot\GoogleShoppingFeed\DataProvider\ParentProductProvider;

class ProductUrlProvider implements AttributeHandlerInterface
{
    private Url $url;
    private ParentProductProvider $productProvider;
    private UrlSuffixProvider $urlSuffixProvider;

    public function __construct(
        Url $url,
        ParentProductProvider $productProvider,
        UrlSuffixProvider $urlSuffixProvider
    ) {
        $this->url = $url;
        $this->productProvider = $productProvider;
        $this->urlSuffixProvider = $urlSuffixProvider;
    }

    public function get(Product $product): ?string
    {
        $parent = $this->productProvider->get($product);
        // Magento's _direct route reuses the URL builder's current store across exports.
        $url = $this->url->getBaseUrl([ '_scope' => (int)$product->getStoreId() ])
            . $parent->getData('url_key') . $this->urlSuffixProvider->get();

        if ($parent === $product) {
            return $url;
        }

        $type = $parent->getTypeInstance();

        if (!$type instanceof Configurable) {
            return $url;
        }

        $query = [];
        $fragment = [];

        foreach ($type->getUsedProductAttributes($parent) as $attributeId => $attribute) {
            $code = $attribute->getAttributeCode();
            $optionId = $product->getData($code);

            if (!$optionId) {
                continue;
            }

            $query[$code] = $optionId;
            $fragment[$attributeId] = $optionId;
        }

        if (!$query) {
            return $url;
        }

        // Swatches read attribute codes from the query and dropdowns read IDs from the fragment.
        return $url . '?' . http_build_query($query, '', '&') . '#' . http_build_query($fragment, '', '&');
    }
}
