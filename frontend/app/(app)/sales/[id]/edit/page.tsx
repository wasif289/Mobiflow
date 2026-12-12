'use client';
import { useParams } from 'next/navigation';
import SaleForm from '@/components/SaleForm';

export default function Page() {
  const { id } = useParams<{ id: string }>();
  return <SaleForm editId={id} />;
}
