import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { ChevronDown, ChevronUp, Package } from 'lucide-react'

type OrderItem = {
  product_name: string
  variant_sku: string | null
  variant_attributes: { attribute: string | null; value: string }[]
  quantity: number
  unit_price_piastres: number
  line_total_piastres: number
}
type Order = {
  id: number
  order_number: string
  status: string
  subtotal_piastres: number
  shipping_piastres: number
  discount_piastres: number
  total_piastres: number
  shipping_governorate: string | null
  shipping_area: string | null
  created_at: string | null
  items_count: number
}
type OrderDetails = Order & {
  items: OrderItem[]
  status_history: { from_status: string | null; to_status: string; created_at: string | null }[]
}
type Paginated<T> = { data: T[]; current_page: number; last_page: number; total: number }

const money = (value: number) => new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP' }).format(value / 100)
const statusNames: Record<string, string> = {
  pending_confirmation: 'في انتظار التأكيد',
  confirmed: 'تم التأكيد',
  preparing: 'قيد التجهيز',
  out_for_delivery: 'خرج للتوصيل',
  delivered: 'تم التسليم',
  cancelled: 'ملغي',
}

function CustomerOrderCard({ order }: { order: Order }) {
  const [expanded, setExpanded] = useState(false)
  const details = useQuery({
    queryKey: ['customer-order', order.id],
    queryFn: async () => {
      const response = await fetch('/account-api/orders/' + order.id, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      })
      if (!response.ok) throw new Error('تعذر تحميل تفاصيل الطلب')
      return (await response.json()).data as OrderDetails
    },
    enabled: expanded,
  })

  return (
    <article className="customer-order-card">
      <button type="button" className="customer-order-summary" onClick={() => setExpanded((value) => !value)} aria-expanded={expanded}>
        <span className="customer-order-icon"><Package size={21} /></span>
        <span className="customer-order-main">
          <strong>{order.order_number}</strong>
          <small>{order.created_at ? new Date(order.created_at).toLocaleDateString('ar-EG') : ''} · {order.items_count} قطعة</small>
        </span>
        <span className={'customer-order-status status-' + order.status}>{statusNames[order.status] ?? order.status}</span>
        <strong className="customer-order-total">{money(order.total_piastres)}</strong>
        {expanded ? <ChevronUp size={18} /> : <ChevronDown size={18} />}
      </button>
      {expanded && (
        <div className="customer-order-details">
          {details.isPending && <p>بنحمّل تفاصيل الطلب...</p>}
          {details.isError && <p role="alert">تعذر تحميل تفاصيل الطلب. حاولي فتحه مرة تانية.</p>}
          {details.data && (
            <>
              <div className="customer-order-items">
                {details.data.items.map((item, index) => (
                  <div className="customer-order-item" key={item.variant_sku ?? index}>
                    <span>
                      <strong>{item.product_name}</strong>
                      <small>{item.variant_attributes.map((attribute) => [attribute.attribute, attribute.value].filter(Boolean).join(': ')).join(' · ')}</small>
                      <small>الكمية: {item.quantity}</small>
                    </span>
                    <strong>{money(item.line_total_piastres)}</strong>
                  </div>
                ))}
              </div>
              <div className="customer-order-totals">
                <span>قيمة المنتجات<strong>{money(details.data.subtotal_piastres)}</strong></span>
                <span>التوصيل<strong>{money(details.data.shipping_piastres)}</strong></span>
                {details.data.discount_piastres > 0 && <span>الخصم<strong>-{money(details.data.discount_piastres)}</strong></span>}
                <span className="total"><b>الإجمالي</b><b>{money(details.data.total_piastres)}</b></span>
              </div>
              <div className="customer-order-timeline">
                <strong>تحديثات حالة الطلب</strong>
                {details.data.status_history.map((entry, index) => (
                  <div key={index}>
                    <span>{statusNames[entry.to_status] ?? entry.to_status}</span>
                    <small>{entry.created_at ? new Date(entry.created_at).toLocaleString('ar-EG') : ''}</small>
                  </div>
                ))}
              </div>
            </>
          )}
        </div>
      )}
    </article>
  )
}

export function CustomerOrders() {
  const orders = useQuery({
    queryKey: ['customer-orders'],
    queryFn: async () => {
      const response = await fetch('/account-api/orders', {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      })
      if (!response.ok) throw new Error('تعذر تحميل سجل الطلبات')
      return response.json() as Promise<Paginated<Order>>
    },
  })

  if (orders.isPending) return <p className="account-loading">بنحمّل سجل طلباتك...</p>
  if (orders.isError) return <p className="account-error" role="alert">حصلت مشكلة في تحميل الطلبات. حاولي تحديث الصفحة.</p>
  if (orders.data.data.length === 0) {
    return (
      <div className="customer-orders-empty">
        <Package size={30} />
        <strong>لسه معندكيش طلبات مرتبطة بالحساب</strong>
        <p>أي طلب جديد تعمليه وإنتِ مسجلة الدخول هيظهر هنا.</p>
      </div>
    )
  }

  return (
    <section className="customer-orders">
      <div className="customer-orders-heading"><h2>سجل طلباتي</h2><span>{orders.data.total} طلب</span></div>
      {orders.data.data.map((order) => <CustomerOrderCard key={order.id} order={order} />)}
    </section>
  )
}
