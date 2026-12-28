<?php

namespace Hop\Bio\Support;

/** The platforms of config/brands.php. A brand keeps its own name; what is an ordinary word is in the reader's language. */
class Brands
{
    /** @return array<string, array<string, mixed>> */
    public static function platforms(): array
    {
        $words = ['email' => __('Email'), 'phone' => __('Phone'), 'website' => __('Website'), 'link' => __('Link')];
        $all = (array) config('brands.platforms', []);
        foreach (array_intersect_key($words, $all) as $id => $name) {
            $all[$id]['name'] = $name;
        }

        return $all;
    }
}
