<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    public function run(): void
    {
        $services = [
            [
                'name' => 'Website Development',
                'slug' => 'website-development',
                'default_delivery_type' => Service::DELIVERY_PROJECT,
                'default_cadence' => null,
                'description' => 'Custom websites, landing pages, corporate portals, and e-commerce builds.',
            ],
            [
                'name' => 'Social Media Marketing',
                'slug' => 'social-media-marketing',
                'default_delivery_type' => Service::DELIVERY_RETAINER,
                'default_cadence' => 'monthly',
                'description' => 'Monthly social media content calendar, reels, community management, and reporting.',
            ],
            [
                'name' => 'Search Engine Optimization (SEO)',
                'slug' => 'seo',
                'default_delivery_type' => Service::DELIVERY_RETAINER,
                'default_cadence' => 'monthly',
                'description' => 'On-page, off-page, technical SEO, keyword ranking, and weekly/monthly progress reports.',
            ],
            [
                'name' => 'Paid Ads & Performance Marketing',
                'slug' => 'paid-ads-ppc',
                'default_delivery_type' => Service::DELIVERY_RETAINER,
                'default_cadence' => 'weekly',
                'description' => 'Meta Ads, Google Ads, TikTok/LinkedIn campaigns with weekly ROAS optimization.',
            ],
            [
                'name' => 'Graphic Design & Branding',
                'slug' => 'graphic-design-branding',
                'default_delivery_type' => Service::DELIVERY_PROJECT,
                'default_cadence' => null,
                'description' => 'Brand identity, logos, company profiles, stationery, and visual guidelines.',
            ],
            [
                'name' => 'Mobile App Development',
                'slug' => 'mobile-app-development',
                'default_delivery_type' => Service::DELIVERY_PROJECT,
                'default_cadence' => null,
                'description' => 'Android and iOS mobile applications with backend APIs and milestone delivery.',
            ],
            [
                'name' => 'Custom Software / CRM / ERP',
                'slug' => 'custom-software-crm',
                'default_delivery_type' => Service::DELIVERY_PROJECT,
                'default_cadence' => null,
                'description' => 'Tailored business software, internal dashboards, and automation systems.',
            ],
            [
                'name' => 'Content & Copywriting',
                'slug' => 'content-copywriting',
                'default_delivery_type' => Service::DELIVERY_RETAINER,
                'default_cadence' => 'monthly',
                'description' => 'Website copy, blogs, sales letters, tender documentation, and ad scripts.',
            ],
        ];

        foreach ($services as $row) {
            Service::updateOrCreate(
                ['slug' => $row['slug']],
                array_merge($row, ['is_active' => true])
            );
        }
    }
}
