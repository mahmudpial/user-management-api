<?php

namespace Database\Seeders;

use App\Models\AffiliateLink;
use App\Models\AffiliateResource;
use Illuminate\Database\Seeder;

class AffiliateResourceSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            [
                'slug' => 'digitalocean',
                'name' => 'DigitalOcean',
                'category' => 'hosting',
                'badge' => 'VPS & Managed DB',
                'pricing_note' => 'Starts around $4–$6/mo',
                'description' => 'Predictable cloud virtual machines (Droplets), managed PostgreSQL/MySQL databases, and S3-compatible object storage well suited for production Laravel APIs and Docker workloads.',
                'features' => [
                    'Clean developer UX with predictable monthly billing',
                    'Managed MySQL, PostgreSQL & Redis clusters',
                    'Global data centers including Singapore (low latency for South Asia)',
                ],
                'platforms' => ['Linux VPS', 'Managed MySQL/Postgres', 'Spaces S3'],
                'official_url' => 'https://www.digitalocean.com/',
                'is_affiliate' => true,
                'is_featured' => true,
                'sort_order' => 1,
            ],
            [
                'slug' => 'cloudways',
                'name' => 'Cloudways',
                'category' => 'hosting',
                'badge' => 'Managed PHP Cloud',
                'pricing_note' => 'Managed plans from ~$11–$14/mo',
                'description' => 'Managed cloud hosting layer over DigitalOcean, Vultr, and AWS designed for PHP & Laravel applications when teams prefer automated backups, staging environments, and server patching without manual DevOps.',
                'features' => [
                    'One-click Laravel staging clones, SSL & automated backups',
                    'Built-in Redis, Varnish & PHP-FPM tuning controls',
                    'Pay-as-you-go scaling across multiple cloud providers',
                ],
                'platforms' => ['Laravel', 'PHP 8.3', 'DigitalOcean / AWS / Vultr'],
                'official_url' => 'https://www.cloudways.com/',
                'is_affiliate' => true,
                'is_featured' => true,
                'sort_order' => 2,
            ],
            [
                'slug' => 'hostinger-vps',
                'name' => 'Hostinger VPS',
                'category' => 'hosting',
                'badge' => 'Budget VPS',
                'pricing_note' => 'Entry VPS plans from ~$4.99/mo',
                'description' => 'Cost-effective KVM virtual private servers with full root SSH access, suitable for solo developers deploying Laravel APIs, queue workers, and portfolio/client staging servers on a tight budget.',
                'features' => [
                    'Full KVM virtualization with dedicated NVMe storage',
                    'Docker & Ubuntu templates ready out of the box',
                    'Automated weekly snapshots and browser terminal access',
                ],
                'platforms' => ['Ubuntu KVM', 'Docker', 'Nginx + PHP-FPM'],
                'official_url' => 'https://www.hostinger.com/vps-hosting',
                'is_affiliate' => true,
                'is_featured' => false,
                'sort_order' => 3,
            ],
            [
                'slug' => 'laravel-forge',
                'name' => 'Laravel Forge',
                'category' => 'developer-tools',
                'badge' => 'Server Provisioning',
                'pricing_note' => 'From $12/mo (Hobby)',
                'description' => 'First-party server provisioning and zero-downtime deployment platform built specifically for Laravel. Configures Nginx, PHP 8.3, Supervisor queue workers, SSL certificates, and scheduled cron jobs automatically.',
                'features' => [
                    'Automated Nginx, PHP-FPM, Supervisor & Let’s Encrypt setup',
                    'Push-to-deploy GitHub integration with custom deploy scripts',
                    'Works directly on your own AWS, DigitalOcean, or Hetzner account',
                ],
                'platforms' => ['DigitalOcean', 'AWS', 'Vultr', 'Hetzner'],
                'official_url' => 'https://forge.laravel.com/',
                'is_affiliate' => false,
                'is_featured' => true,
                'sort_order' => 4,
            ],
            [
                'slug' => 'tableplus',
                'name' => 'TablePlus',
                'category' => 'developer-tools',
                'badge' => 'Database GUI',
                'pricing_note' => 'Free tier / Paid license',
                'description' => 'Native, fast GUI client for relational and key-value databases including MySQL, PostgreSQL, SQLite, and Redis.',
                'features' => [
                    'Native performance with SSH tunnel & TLS encryption support',
                    'Safe inline editing with SQL preview before commit',
                    'Supports MySQL, PostgreSQL, SQLite & Redis in one client',
                ],
                'platforms' => ['macOS', 'Windows', 'Linux'],
                'official_url' => 'https://tableplus.com/',
                'is_affiliate' => false,
                'is_featured' => false,
                'sort_order' => 5,
            ],
            [
                'slug' => 'phpstorm',
                'name' => 'JetBrains PhpStorm',
                'category' => 'developer-tools',
                'badge' => 'PHP & Laravel IDE',
                'pricing_note' => 'Subscription (Free for students/OSS)',
                'description' => 'Deep static analysis IDE for PHP 8.3+, Laravel, SQL, and TypeScript with automated refactoring, Xdebug, and integrated database inspection.',
                'features' => [
                    'First-class PHP 8.3 type inference & Laravel navigation',
                    'Integrated Xdebug profiler, PHPUnit/Pest runner & SQL inspector',
                    'Safe cross-project rename and namespace refactoring',
                ],
                'platforms' => ['macOS', 'Windows', 'Linux'],
                'official_url' => 'https://www.jetbrains.com/phpstorm/',
                'is_affiliate' => false,
                'is_featured' => false,
                'sort_order' => 6,
            ],
            [
                'slug' => 'cursor-ide',
                'name' => 'Cursor',
                'category' => 'ai-tools',
                'badge' => 'AI Code Editor',
                'pricing_note' => 'Free tier / Pro from $20/mo',
                'description' => 'VS Code-based AI editor built for multi-file codebase navigation, boilerplate generation, and refactoring across Laravel and Vue 3 projects.',
                'features' => [
                    'Codebase-wide context indexing and multi-file edits',
                    'Full compatibility with existing VS Code extensions',
                    'Helpful for writing Pest/PHPUnit tests and migration drafts faster',
                ],
                'platforms' => ['macOS', 'Windows', 'Linux'],
                'official_url' => 'https://www.cursor.com/',
                'is_affiliate' => false,
                'is_featured' => true,
                'sort_order' => 7,
            ],
            [
                'slug' => 'neon-postgres',
                'name' => 'Neon Serverless Postgres',
                'category' => 'ecommerce',
                'badge' => 'Serverless Database',
                'pricing_note' => 'Free tier / Pay-as-you-go',
                'description' => 'Serverless PostgreSQL platform with instant database branching for preview environments, autoscaling compute, and point-in-time recovery.',
                'features' => [
                    'Copy-on-write database branches for PR previews and testing',
                    'Generous free tier for side projects and staging APIs',
                    'Standard PostgreSQL wire compatibility with Laravel PDO',
                ],
                'platforms' => ['PostgreSQL', 'Laravel', 'Branching DB'],
                'official_url' => 'https://neon.tech/',
                'is_affiliate' => true,
                'is_featured' => false,
                'sort_order' => 8,
            ],
            [
                'slug' => 'cloudflare',
                'name' => 'Cloudflare',
                'category' => 'ecommerce',
                'badge' => 'DNS, CDN & WAF',
                'pricing_note' => 'Generous Free Plan / Pro from $20/mo',
                'description' => 'Global edge DNS, SSL termination, DDoS mitigation, Web Application Firewall, and zero-egress R2 object storage.',
                'features' => [
                    'Free global DNS, edge caching, and automatic SSL/TLS',
                    'Rate limiting & WAF rules to protect auth and API endpoints',
                    'S3-compatible R2 storage with zero egress fees',
                ],
                'platforms' => ['DNS', 'CDN', 'R2 Storage', 'WAF'],
                'official_url' => 'https://www.cloudflare.com/',
                'is_affiliate' => false,
                'is_featured' => false,
                'sort_order' => 9,
            ],
        ];

        foreach ($items as $item) {
            $resource = AffiliateResource::updateOrCreate(
                ['slug' => $item['slug']],
                array_merge($item, ['is_active' => true])
            );

            // Seed a starter redirect link for affiliate-eligible tools (replace destination_url in /admin/affiliate with your partner referral URL)
            if ($item['is_affiliate']) {
                AffiliateLink::firstOrCreate(
                    ['slug' => $item['slug']],
                    [
                        'affiliate_resource_id' => $resource->id,
                        'label' => $item['name'].' (Starter Link)',
                        'destination_url' => $item['official_url'],
                        'allowed_domain' => AffiliateLink::extractHost($item['official_url']),
                        'campaign_name' => 'resources',
                        'is_active' => true,
                    ]
                );
            }
        }
    }
}
