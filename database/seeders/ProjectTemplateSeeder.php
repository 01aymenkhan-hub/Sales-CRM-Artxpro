<?php

namespace Database\Seeders;

use App\Models\ClientProject;
use App\Models\ProjectTemplate;
use App\Models\Service;
use Illuminate\Database\Seeder;

class ProjectTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $servicesBySlug = Service::all()->keyBy('slug');

        $templates = [
            [
                'name' => 'Website & Software Development',
                'service_slug' => 'website-development',
                'delivery_type' => ClientProject::DELIVERY_PROJECT,
                'retainer_cadence' => null,
                'description' => 'Standard 5-stage milestone workflow for websites, e-commerce portals, and custom web applications.',
                'default_milestones' => [
                    ['title' => 'Requirements & Planning', 'description' => 'Finalize sitemap, scope, credentials, and project brief.', 'relative_days' => 4, 'weight' => 15, 'default_role' => 'Project Lead'],
                    ['title' => 'UI/UX Design', 'description' => 'Design homepage and key page layouts for client approval.', 'relative_days' => 10, 'weight' => 20, 'default_role' => 'UI/UX Designer'],
                    ['title' => 'Development', 'description' => 'Build responsive frontend, CMS/backend features, and integrations.', 'relative_days' => 24, 'weight' => 35, 'default_role' => 'Web Developer'],
                    ['title' => 'Testing & Client Approval', 'description' => 'QA testing on staging URL and client sign-off.', 'relative_days' => 30, 'weight' => 15, 'default_role' => 'QA / Developer'],
                    ['title' => 'Deployment & Handover', 'description' => 'Go live on production domain, SSL check, and handover training.', 'relative_days' => 35, 'weight' => 15, 'default_role' => 'Web Developer'],
                ],
            ],
            [
                'name' => 'Social Media Management (Monthly)',
                'service_slug' => 'social-media-marketing',
                'delivery_type' => ClientProject::DELIVERY_RETAINER,
                'retainer_cadence' => 'monthly',
                'description' => 'Recurring monthly social media workflow from content calendar to performance reporting.',
                'default_milestones' => [
                    ['title' => 'Monthly Content Planning', 'description' => 'Prepare monthly content calendar, campaign themes, and post schedule.', 'relative_days' => 4, 'weight' => 20, 'default_role' => 'SMM Strategist'],
                    ['title' => 'Content Creation', 'description' => 'Design creatives, reels, captions, and hashtag sets.', 'relative_days' => 10, 'weight' => 25, 'default_role' => 'Graphic Designer'],
                    ['title' => 'Client Approval', 'description' => 'Share batch with client and incorporate feedback.', 'relative_days' => 14, 'weight' => 15, 'default_role' => 'Account Manager'],
                    ['title' => 'Publishing & Community Management', 'description' => 'Schedule posts and actively manage comments/DMs throughout the cycle.', 'relative_days' => 26, 'weight' => 25, 'default_role' => 'SMM Manager'],
                    ['title' => 'Monthly Performance Report', 'description' => 'Compile engagement, reach, and growth report and share with client.', 'relative_days' => 30, 'weight' => 15, 'default_role' => 'SMM Manager'],
                ],
            ],
            [
                'name' => 'SEO Services (Monthly)',
                'service_slug' => 'seo',
                'delivery_type' => ClientProject::DELIVERY_RETAINER,
                'retainer_cadence' => 'monthly',
                'description' => 'Recurring monthly SEO workflow covering audit, optimization, weekly updates, and ranking reports.',
                'default_milestones' => [
                    ['title' => 'Initial Audit & Keyword Review', 'description' => 'Technical health check, crawl fixes, and priority keyword mapping.', 'relative_days' => 5, 'weight' => 25, 'default_role' => 'SEO Specialist'],
                    ['title' => 'Strategy & On-Page / Off-Page Optimization', 'description' => 'Execute meta updates, content optimization, and quality backlinks.', 'relative_days' => 15, 'weight' => 35, 'default_role' => 'SEO Specialist'],
                    ['title' => 'Weekly Progress Updates', 'description' => 'Share mid-cycle ranking movement and completed tasks with client.', 'relative_days' => 22, 'weight' => 20, 'default_role' => 'SEO Specialist'],
                    ['title' => 'Monthly Performance Report', 'description' => 'Deliver full traffic, keyword ranking, and next-month plan PDF.', 'relative_days' => 30, 'weight' => 20, 'default_role' => 'SEO Lead'],
                ],
            ],
            [
                'name' => 'Digital Marketing & Paid Ads',
                'service_slug' => 'paid-ads-ppc',
                'delivery_type' => ClientProject::DELIVERY_RETAINER,
                'retainer_cadence' => 'monthly',
                'description' => 'End-to-end performance marketing cycle for Meta, Google, and TikTok ad campaigns.',
                'default_milestones' => [
                    ['title' => 'Campaign Planning', 'description' => 'Define audience targeting, budget split, and KPI goals.', 'relative_days' => 3, 'weight' => 15, 'default_role' => 'Media Buyer'],
                    ['title' => 'Campaign Setup', 'description' => 'Configure pixels, tracking, ad sets, and creatives.', 'relative_days' => 7, 'weight' => 20, 'default_role' => 'Media Buyer'],
                    ['title' => 'Campaign Launch', 'description' => 'Launch ads and verify lead/conversion tracking.', 'relative_days' => 10, 'weight' => 15, 'default_role' => 'Media Buyer'],
                    ['title' => 'Monitoring & Optimization', 'description' => 'Optimize CPL/ROAS, pause underperformers, and scale winning ads.', 'relative_days' => 24, 'weight' => 30, 'default_role' => 'Media Buyer'],
                    ['title' => 'Performance Reporting', 'description' => 'Deliver spend, leads, CPL, and ROAS summary report to client.', 'relative_days' => 30, 'weight' => 20, 'default_role' => 'Media Buyer'],
                ],
            ],
            [
                'name' => 'Graphic Design & Branding',
                'service_slug' => 'graphic-design-branding',
                'delivery_type' => ClientProject::DELIVERY_PROJECT,
                'retainer_cadence' => null,
                'description' => 'Structured branding & visual identity delivery from discovery to final files.',
                'default_milestones' => [
                    ['title' => 'Brand Discovery & Moodboard', 'description' => 'Gather brand preferences, colors, and reference styles.', 'relative_days' => 3, 'weight' => 20, 'default_role' => 'Brand Designer'],
                    ['title' => 'Initial Design Concepts', 'description' => 'Present logo and visual direction options to client.', 'relative_days' => 8, 'weight' => 35, 'default_role' => 'Brand Designer'],
                    ['title' => 'Revisions & Client Sign-Off', 'description' => 'Refine chosen concept based on client feedback.', 'relative_days' => 13, 'weight' => 25, 'default_role' => 'Brand Designer'],
                    ['title' => 'Final Assets & Brand Kit Handover', 'description' => 'Deliver print/web source files and usage guidelines.', 'relative_days' => 16, 'weight' => 20, 'default_role' => 'Brand Designer'],
                ],
            ],
            [
                'name' => 'Mobile App / Custom Software',
                'service_slug' => 'mobile-app-development',
                'delivery_type' => ClientProject::DELIVERY_PROJECT,
                'retainer_cadence' => null,
                'description' => 'Milestone workflow for Android/iOS apps and custom CRM/ERP software builds.',
                'default_milestones' => [
                    ['title' => 'Architecture & Specification', 'description' => 'Finalize user flows, API plan, and technical milestones.', 'relative_days' => 5, 'weight' => 15, 'default_role' => 'Tech Lead'],
                    ['title' => 'UI/UX Prototype', 'description' => 'Clickable app screens and client design approval.', 'relative_days' => 14, 'weight' => 20, 'default_role' => 'UI/UX Designer'],
                    ['title' => 'Core Build & API Integration', 'description' => 'Implement frontend screens, backend APIs, and database.', 'relative_days' => 35, 'weight' => 40, 'default_role' => 'App Developer'],
                    ['title' => 'QA Testing & UAT', 'description' => 'Internal QA and client acceptance testing.', 'relative_days' => 42, 'weight' => 15, 'default_role' => 'QA Engineer'],
                    ['title' => 'Store Release & Handover', 'description' => 'Publish build, share documentation, and finalize handover.', 'relative_days' => 48, 'weight' => 10, 'default_role' => 'App Developer'],
                ],
            ],
        ];

        foreach ($templates as $tpl) {
            $service = $servicesBySlug->get($tpl['service_slug']);
            ProjectTemplate::updateOrCreate(
                [
                    'name' => $tpl['name'],
                    'scope' => ProjectTemplate::SCOPE_SHARED,
                ],
                [
                    'service_id' => $service?->id,
                    'created_by' => null,
                    'delivery_type' => $tpl['delivery_type'],
                    'retainer_cadence' => $tpl['retainer_cadence'],
                    'description' => $tpl['description'],
                    'default_milestones' => $tpl['default_milestones'],
                    'is_default' => true,
                    'is_active' => true,
                ]
            );
        }
    }
}
