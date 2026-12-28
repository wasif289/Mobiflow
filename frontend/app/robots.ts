import type { MetadataRoute } from 'next';
import { SITE_URL } from '@/components/landing/site';

export default function robots(): MetadataRoute.Robots {
  return {
    rules: { userAgent: '*', allow: ['/', '/register', '/login', '/terms', '/privacy', '/refund', '/delivery', '/contact'], disallow: ['/platform', '/api', '/dashboard', '/reset-password'] },
    sitemap: `${SITE_URL}/sitemap.xml`,
  };
}
