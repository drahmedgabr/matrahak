import { useState, type FormEvent } from 'react'
import { Search, PackageCheck, Truck, CheckCircle2, Clock3 } from 'lucide-react'
import { apiRequest, ApiError } from '../../lib/api'

type TrackedOrder = {
  order_number: string
  status: string
  created_at: string | null
  shipping_governorate: string | null
  shipping_area: string | null
  subtotal_piastres: number
  shipping_piastres: number
  coupon_code: string | null
  discount_piastres: number
  total_piastres: number
  items: { product_name: string; variant_attributes: { attribute: string | null; value: string }[] | null; quantity: number; line_total_piastres: number }[]
  status_history: { to_status: string; created_at: string | null }[]
}
const labels: Record<string, string> = {
  pending_confirmation: 'في انتظار التأكيد',
  confirmed: 'تم تأكيد الطلب',
  preparing: 'جاري تجهيز الطلب',
  out_for_delivery: 'الطلب خرج للتوصيل',
  delivered: 'تم التسليم',
  cancelled: 'الطلب اتلغى',
}
const stages = ['pending_confirmation', 'confirmed', 'preparing', 'out_for_delivery', 'delivered']
const money = (value: number) => new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP' }).format(value / 100)
const date = (value: string | null) => value ? new Date(value).toLocaleString('ar-EG', { dateStyle: 'medium', timeStyle: 'short' }) : '—'

export function TrackOrderPage() {
  const [orderNumber, setOrderNumber] = useState('')
  const [phone, setPhone] = useState('')
  const [order, setOrder] = useState<TrackedOrder | null>(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(false)

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError('')
    setOrder(null)
    setLoading(true)
    try {
      const result = await apiRequest<{ data: TrackedOrder }>('orders/track', {
        method: 'POST',
        body: JSON.stringify({ order_number: orderNumber.trim().toUpperCase(), phone: phone.trim() }),
      })
      setOrder(result.data)
    } catch (reason) {
      setError(reason instanceof ApiError ? reason.message : 'حصلت مشكلة في الاتصال. حاولي تاني.')
    } finally {
      setLoading(false)
    }
  }

  const isCancelled = order?.status === 'cancelled'
  const currentIndex = order ? stages.indexOf(order.status) : -1
  const history = order?.status_history.slice().reverse() ?? []

  return (
    <div className="track-order-page" dir="rtl">
      <div className="shop-heading"><span className="eyebrow">متابعة الطلب</span><h1>طلبك وصل لفين؟</h1><p>اكتبي رقم الطلب ورقم الموبايل اللي سجلتي بيه الطلب عشان تشوفي آخر تحديث.</p></div>
      <form className="track-order-form" onSubmit={submit}>
        <label>رقم الطلب<input required maxLength={32} value={orderNumber} onChange={(event) => setOrderNumber(event.target.value)} placeholder="مثال: MH-XXXXXXXXXX" autoCapitalize="characters"/></label>
        <label>رقم الموبايل<input required minLength={8} maxLength={30} type="tel" value={phone} onChange={(event) => setPhone(event.target.value)} placeholder="01xxxxxxxxx" dir="ltr"/></label>
        <button className="primary-button" disabled={loading}><Search size={16}/>{loading ? 'بندور على طلبك...' : 'عرض حالة الطلب'}</button>
      </form>
      {error && <p className="form-error track-error" role="alert">{error}</p>}
      {order && (
        <section className="tracked-order">
          <header className="tracked-order-header"><div><span className="eyebrow">رقم الطلب</span><h2>{order.order_number}</h2><small>تاريخ الطلب: {date(order.created_at)}</small></div><span className={'admin-status status-' + order.status}>{labels[order.status] ?? order.status}</span></header>
          {isCancelled ? <div className="track-cancelled">الطلب ده اتلغى. لو محتاجة مساعدة، تواصلي مع خدمة العملاء.</div> : (
            <div className="tracking-steps">
              {stages.map((stage, index) => <div className={'tracking-step ' + (index <= currentIndex ? 'completed' : '')} key={stage}><span className="tracking-step-icon">{index === 0 ? <Clock3 size={17}/> : index === 3 ? <Truck size={17}/> : index === 4 ? <CheckCircle2 size={17}/> : <PackageCheck size={17}/>}</span><strong>{labels[stage]}</strong></div>)}
            </div>
          )}
          <div className="tracked-order-grid">
            <div className="tracked-card"><h3>تفاصيل التوصيل</h3><p>{order.shipping_governorate ?? '—'}{order.shipping_area ? ' — ' + order.shipping_area : ''}</p><small>العنوان التفصيلي تم تسجيله مع الطلب.</small></div>
            <div className="tracked-card"><h3>ملخص الحساب</h3><div><span>قيمة المنتجات</span><strong>{money(order.subtotal_piastres)}</strong></div><div><span>مصاريف التوصيل</span><strong>{money(order.shipping_piastres)}</strong></div>{order.coupon_code && <div><span>خصم {order.coupon_code}</span><strong>− {money(order.discount_piastres)}</strong></div>}<div className="tracked-total"><span>الإجمالي</span><strong>{money(order.total_piastres)}</strong></div></div>
          </div>
          <div className="tracked-card tracked-items"><h3>المنتجات</h3>{order.items.map((item, index) => <div className="tracked-item" key={index}><span><strong>{item.product_name} × {item.quantity}</strong><small>{(item.variant_attributes ?? []).map((attribute) => attribute.value).join(' / ')}</small></span><strong>{money(item.line_total_piastres)}</strong></div>)}</div>
          <div className="tracked-card"><h3>سجل تحديثات الطلب</h3><ol className="track-history">{history.map((item, index) => <li key={index}><strong>{labels[item.to_status] ?? item.to_status}</strong><small>{date(item.created_at)}</small></li>)}</ol></div>
        </section>
      )}
    </div>
  )
}
