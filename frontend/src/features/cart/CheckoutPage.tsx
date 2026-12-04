import { useState, type FormEvent } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useCart } from './CartContext'
import { apiRequest, ApiError } from '../../lib/api'

type OrderResponse = {
  data: {
    order_number: string
    status: string
    subtotal_piastres: number
    shipping_piastres: number
    total_piastres: number
    message: string
  }
}
type FieldErrors = Record<string, string[]>

const money = (value: number) => new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP' }).format(value / 100)

export function CheckoutPage() {
  const { items, subtotalPiastres, clearCart } = useCart()
  const navigate = useNavigate()
  const [errors, setErrors] = useState<FieldErrors>({})
  const [formError, setFormError] = useState('')
  const [submitting, setSubmitting] = useState(false)
  const [order, setOrder] = useState<OrderResponse['data'] | null>(null)

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setErrors({})
    setFormError('')
    const form = new FormData(event.currentTarget)
    const payload = {
      customer: {
        name: String(form.get('name') ?? '').trim(),
        phone: String(form.get('phone') ?? '').trim(),
        email: String(form.get('email') ?? '').trim() || null,
        city: String(form.get('city') ?? '').trim(),
        address: String(form.get('address') ?? '').trim(),
        address_details: String(form.get('address_details') ?? '').trim() || null,
        notes: String(form.get('notes') ?? '').trim() || null,
      },
      items: items.map((item) => ({ variant_id: item.variantId, quantity: item.quantity })),
    }

    setSubmitting(true)
    try {
      const result = await apiRequest<OrderResponse>('orders', { method: 'POST', body: JSON.stringify(payload) })
      setOrder(result.data)
      clearCart()
    } catch (error) {
      if (error instanceof ApiError) {
        setErrors(error.errors ?? {})
        setFormError(error.message)
      } else {
        setFormError('حصلت مشكلة غير متوقعة. حاولي تاني.')
      }
    } finally {
      setSubmitting(false)
    }
  }

  if (order) return (
    <div className="page-state order-success">
      <span className="success-mark">✓</span>
      <span className="eyebrow">طلبك وصلنا</span>
      <h1>شكرًا لثقتك في مطرحك</h1>
      <p>رقم الطلب: <strong>{order.order_number}</strong></p>
      <p>{order.message}</p>
      <div className="success-total">الإجمالي المبدئي: {money(order.total_piastres)}</div>
      <Link className="primary-button" to="/">العودة للرئيسية</Link>
    </div>
  )

  const hasDemoItems = items.some((item) => item.isDemo)
  if (!items.length) return (
    <div className="page-state">
      <h1>مفيش منتجات لإتمام الطلب</h1>
      <p>ضيفي المنتجات للسلة الأول.</p>
      <Link className="primary-button" to="/shop">تسوقي دلوقتي</Link>
    </div>
  )

  return (
    <div className="checkout-page">
      <div className="shop-heading"><span className="eyebrow">بيانات التوصيل</span><h1>إتمام الطلب</h1><p>طلب بدون إنشاء حساب، وفريقنا هيتواصل معاكي للتأكيد.</p></div>
      {hasDemoItems && <div className="demo-notice">السلة فيها منتجات تجريبية، ومش هنقدر نبعت طلب حقيقي بيها. استبدليها بمنتجات فعلية بعد تجهيز الكتالوج.</div>}
      {formError && <p className="form-error" role="alert">{formError}</p>}
      {errors.items && <p className="form-error">{errors.items[0]}</p>}
      <div className="checkout-layout">
        <form className="checkout-form" onSubmit={handleSubmit}>
          <h2>بياناتك</h2>
          <div className="form-grid">
            <label>الاسم بالكامل<input name="name" required maxLength={160} autoComplete="name" />{errors['customer.name'] && <small>{errors['customer.name'][0]}</small>}</label>
            <label>رقم الموبايل<input name="phone" required minLength={8} maxLength={30} type="tel" autoComplete="tel" placeholder="01xxxxxxxxx" />{errors['customer.phone'] && <small>{errors['customer.phone'][0]}</small>}</label>
            <label className="form-full">البريد الإلكتروني (اختياري)<input name="email" type="email" autoComplete="email" />{errors['customer.email'] && <small>{errors['customer.email'][0]}</small>}</label>
            <label>المحافظة / المدينة<input name="city" required maxLength={120} autoComplete="address-level2" />{errors['customer.city'] && <small>{errors['customer.city'][0]}</small>}</label>
            <label className="form-full">العنوان بالتفصيل<input name="address" required maxLength={500} autoComplete="street-address" />{errors['customer.address'] && <small>{errors['customer.address'][0]}</small>}</label>
            <label className="form-full">علامة مميزة أو تفاصيل إضافية<input name="address_details" maxLength={500} /></label>
            <label className="form-full">ملاحظات الطلب<textarea name="notes" rows={3} maxLength={2000} /></label>
          </div>
          <div className="payment-note"><strong>طريقة الدفع</strong><span>الدفع عند الاستلام — تأكيد الطلب هاتليفونيًا قبل الشحن.</span></div>
          <button className="primary-button submit-order" type="submit" disabled={submitting || hasDemoItems}>
            {submitting ? 'بنرسل طلبك...' : 'تأكيد وإرسال الطلب'}
          </button>
          {hasDemoItems && <small className="blocked-note">إرسال الطلب متوقف لأن المنتجات الحالية تجريبية.</small>}
          <Link className="continue-shopping" to="/cart">الرجوع للسلة وتعديل المنتجات</Link>
        </form>
        <aside className="cart-summary checkout-summary">
          <h2>ملخص طلبك</h2>
          {items.map((item) => <div className="checkout-item" key={item.variantId}><span>{item.productName} × {item.quantity}</span><strong>{money(item.unitPricePiastres * item.quantity)}</strong></div>)}
          <div className="summary-total"><span>الإجمالي المبدئي</span><strong>{money(subtotalPiastres)}</strong></div>
          <p>مصاريف التوصيل هتتحدد وتتأكد معاكي قبل اعتماد الطلب.</p>
        </aside>
      </div>
    </div>
  )
}
