import type { MetadataRoute } from 'next';
import { SITE_URL } from '@/components/landing/site';

export default function sitemap(): MetadataRoute.Sitemap {
  return ['', '/register', '/login', '/terms', '/privacy', '/refund', '/delivery', '/contact'].map((p) => ({
    url: `${SITE_URL}${p}`, changeFrequency: p ? 'monthly' : 'weekly', priority: p ? 0.5 : 1,
  }));
}
