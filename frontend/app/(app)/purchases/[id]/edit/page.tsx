'use client';
import { useParams } from 'next/navigation';
import PurchaseForm from '@/components/PurchaseForm';

export default function Page() {
  const { id } = useParams<{ id: string }>();
  return <PurchaseForm editId={id} />;
}
