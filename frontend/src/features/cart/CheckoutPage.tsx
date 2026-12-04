import { useEffect, useState, type FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { useCart } from './CartContext'
import { apiRequest, ApiError } from '../../lib/api'

type OrderResponse = {
  data: {
    order_number: string
    status: string
    subtotal_piastres: number
    shipping_piastres: number
    coupon_code?: string | null
    discount_piastres?: number
    total_piastres: number
    message: string
  }
}
type FieldErrors = Record<string, string[]>
type ShippingZone = { id: number; governorate: string; area: string; fee_piastres: number; free_shipping_threshold_piastres: number | null; estimated_days: number }
type CouponPreview = { code: string; discount_piastres: number; subtotal_piastres: number; message: string }

const money = (value: number) => new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP' }).format(value / 100)
const CHECKOUT_IDEMPOTENCY_STORAGE_KEY = 'matrahak.checkout.idempotency-key'

function getCheckoutIdempotencyKey(): string {
  try {
    const existing = window.sessionStorage.getItem(CHECKOUT_IDEMPOTENCY_STORAGE_KEY)
    if (existing) return existing
    const key = window.crypto.randomUUID()
    window.sessionStorage.setItem(CHECKOUT_IDEMPOTENCY_STORAGE_KEY, key)
    return key
  } catch {
    return window.crypto.randomUUID()
  }
}

export function CheckoutPage() {
  const { items, subtotalPiastres, clearCart } = useCart()
  const [errors, setErrors] = useState<FieldErrors>({})
  const [formError, setFormError] = useState('')
  const [submitting, setSubmitting] = useState(false)
  const [idempotencyKey] = useState(getCheckoutIdempotencyKey)
  const [order, setOrder] = useState<OrderResponse['data'] | null>(null)
  const [shippingZones, setShippingZones] = useState<ShippingZone[]>([])
  const [shippingLoading, setShippingLoading] = useState(true)
  const [shippingLoadError, setShippingLoadError] = useState('')
  const [selectedGovernorate, setSelectedGovernorate] = useState('')
  const [selectedZoneId, setSelectedZoneId] = useState('')
  const [couponInput, setCouponInput] = useState('')
  const [appliedCoupon, setAppliedCoupon] = useState<CouponPreview | null>(null)
  const [couponError, setCouponError] = useState('')
  const [couponLoading, setCouponLoading] = useState(false)

  useEffect(() => {
    let active = true
    apiRequest<{ data: ShippingZone[] }>('shipping-zones')
      .then((result) => { if (active) setShippingZones(result.data) })
      .catch(() => { if (active) setShippingLoadError('تعذر تحميل مناطق التوصيل. حدّثي الصفحة وحاولي تاني.') })
      .finally(() => { if (active) setShippingLoading(false) })
    return () => { active = false }
  }, [])

  const governorates = Array.from(new Set(shippingZones.map((zone) => zone.governorate)))
  const areas = shippingZones.filter((zone) => zone.governorate === selectedGovernorate)
  const selectedZone = shippingZones.find((zone) => String(zone.id) === selectedZoneId) ?? null
  const shippingFee = selectedZone && selectedZone.free_shipping_threshold_piastres !== null && subtotalPiastres >= selectedZone.free_shipping_threshold_piastres ? 0 : selectedZone?.fee_piastres ?? 0
  const discount = appliedCoupon?.discount_piastres ?? 0

  async function applyCoupon() {
    if (!couponInput.trim()) { setCouponError('اكتبي كود الخصم الأول.'); return }
    setCouponLoading(true); setCouponError('')
    try {
      const result = await apiRequest<{ data: CouponPreview }>('coupons/validate', {
        method: 'POST',
        body: JSON.stringify({ code: couponInput.trim(), items: items.map((item) => ({ variant_id: item.variantId, quantity: item.quantity })) }),
      })
      setAppliedCoupon(result.data)
      setCouponInput(result.data.code)
    } catch (reason) {
      setAppliedCoupon(null)
      setCouponError(reason instanceof ApiError ? reason.message : 'تعذر التحقق من كود الخصم.')
    } finally { setCouponLoading(false) }
  }

  function removeCoupon() { setAppliedCoupon(null); setCouponInput(''); setCouponError('') }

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
        address: String(form.get('address') ?? '').trim(),
        address_details: String(form.get('address_details') ?? '').trim() || null,
        notes: String(form.get('notes') ?? '').trim() || null,
      },
      items: items.map((item) => ({ variant_id: item.variantId, quantity: item.quantity })),
      shipping_zone_id: Number(selectedZoneId),
      ...(appliedCoupon ? { coupon_code: appliedCoupon.code } : {}),
    }

    if (!selectedZone) {
      setFormError('اختاري منطقة التوصيل الأول.')
      return
    }

    setSubmitting(true)
    try {
      const result = await apiRequest<OrderResponse>('orders', {
        method: 'POST',
        headers: { 'Idempotency-Key': idempotencyKey },
        body: JSON.stringify(payload),
      })
      try { window.sessionStorage.removeItem(CHECKOUT_IDEMPOTENCY_STORAGE_KEY) } catch { /* session storage may be unavailable */ }
      setOrder(result.data)
      clearCart()
    } catch (error) {
      if (error instanceof ApiError) {
        setErrors(error.errors ?? {})
        if (error.errors?.coupon_code?.[0]) {
          setAppliedCoupon(null)
          setCouponError(error.errors.coupon_code[0])
        }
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
      <div className="success-total">{order.coupon_code && <>كود الخصم: {order.coupon_code}<br/>قيمة الخصم: {money(order.discount_piastres ?? 0)}<br/></>}مصاريف التوصيل: {money(order.shipping_piastres)}<br/>الإجمالي بعد الخصم: {money(order.total_piastres)}</div>
      <div className="success-actions"><Link className="primary-button" to="/track-order">تابعي حالة طلبك</Link><Link className="continue-shopping" to="/">العودة للرئيسية</Link></div>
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
            <label>المحافظة<select required value={selectedGovernorate} onChange={(event) => { setSelectedGovernorate(event.target.value); setSelectedZoneId('') }}><option value="">اختاري المحافظة</option>{governorates.map((governorate) => <option key={governorate} value={governorate}>{governorate}</option>)}</select></label>
            <label>المنطقة / المركز<select required value={selectedZoneId} disabled={!selectedGovernorate || shippingLoading} onChange={(event) => setSelectedZoneId(event.target.value)}><option value="">اختاري المنطقة</option>{areas.map((zone) => <option key={zone.id} value={zone.id}>{zone.area}</option>)}</select></label>
            {shippingLoadError && <p className="form-error form-full">{shippingLoadError}</p>}
            {!shippingLoading && !shippingZones.length && !shippingLoadError && <p className="form-error form-full">مناطق التوصيل لسه مش متسجلة. تواصلي معانا أو حاولي لاحقًا.</p>}
            {errors.shipping_zone_id && <p className="form-error form-full">{errors.shipping_zone_id[0]}</p>}
            <label className="form-full">العنوان بالتفصيل<input name="address" required maxLength={500} autoComplete="street-address" />{errors['customer.address'] && <small>{errors['customer.address'][0]}</small>}</label>
            <label className="form-full">علامة مميزة أو تفاصيل إضافية<input name="address_details" maxLength={500} /></label>
            <label className="form-full">ملاحظات الطلب<textarea name="notes" rows={3} maxLength={2000} /></label>
          </div>
          <div className="payment-note"><strong>طريقة الدفع</strong><span>الدفع عند الاستلام — تأكيد الطلب هاتليفونيًا قبل الشحن.</span></div>
          <button className="primary-button submit-order" type="submit" disabled={submitting || hasDemoItems || !selectedZone || shippingLoading}>
            {submitting ? 'بنرسل طلبك...' : 'تأكيد وإرسال الطلب'}
          </button>
          {hasDemoItems && <small className="blocked-note">إرسال الطلب متوقف لأن المنتجات الحالية تجريبية.</small>}
          <Link className="continue-shopping" to="/cart">الرجوع للسلة وتعديل المنتجات</Link>
        </form>
        <aside className="cart-summary checkout-summary">
          <h2>ملخص طلبك</h2>
          {items.map((item) => <div className="checkout-item" key={item.variantId}><span>{item.productName} × {item.quantity}</span><strong>{money(item.unitPricePiastres * item.quantity)}</strong></div>)}
          <div className="coupon-checkout"><label htmlFor="checkout-coupon">كود الخصم</label><div className="coupon-checkout-entry"><input id="checkout-coupon" value={couponInput} onChange={(event) => { setCouponInput(event.target.value.toUpperCase()); setAppliedCoupon(null); setCouponError('') }} placeholder="اكتبي الكود هنا" maxLength={40}/><button type="button" onClick={() => void applyCoupon()} disabled={couponLoading || !couponInput.trim()}>{couponLoading ? 'جاري التحقق...' : 'تطبيق'}</button></div>{couponError && <small className="coupon-inline-error" role="alert">{couponError}</small>}{appliedCoupon && <div className="coupon-applied"><span>تم تطبيق {appliedCoupon.code}</span><button type="button" onClick={removeCoupon}>إزالة</button></div>}</div>
          <div className="checkout-item"><span>مصاريف التوصيل{selectedZone ? ` — ${selectedZone.estimated_days} أيام تقريبًا` : ''}</span><strong>{selectedZone ? money(shippingFee) : 'اختاري المنطقة'}</strong></div>
          {discount > 0 && <div className="checkout-item coupon-discount-line"><span>خصم الكوبون</span><strong>− {money(discount)}</strong></div>}
          <div className="summary-total"><span>الإجمالي بعد الخصم</span><strong>{money(subtotalPiastres - discount + shippingFee)}</strong></div>
          <p>قيمة التوصيل بتتحسب حسب المنطقة، والشحن المجاني بيتطبق تلقائيًا لو الطلب وصل للحد المحدد.</p>
        </aside>
      </div>
    </div>
  )
}
