import { useEffect, useState, type FormEvent } from 'react'
import { BadgePercent, Plus, RefreshCw, Pencil, Power } from 'lucide-react'

type AdminRequest = <T>(path: string, init?: RequestInit) => Promise<T>
type Coupon = {
  id: number
  code: string
  type: 'percentage' | 'fixed'
  value: number
  minimum_subtotal_piastres: number
  maximum_discount_piastres: number | null
  usage_limit: number | null
  usage_count: number
  starts_at: string | null
  expires_at: string | null
  is_active: boolean
  orders_count?: number
}
type CouponForm = {
  code: string; type: 'percentage' | 'fixed'; value: string; minimum: string
  maximum: string; usageLimit: string; startsAt: string; expiresAt: string; active: boolean
}
const emptyForm: CouponForm = { code: '', type: 'percentage', value: '10', minimum: '0', maximum: '', usageLimit: '', startsAt: '', expiresAt: '', active: true }
const money = (value: number) => new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP' }).format(value / 100)
const toLocalInput = (value: string | null) => value ? value.slice(0, 16) : ''

export function CouponManager({ request }: { request: AdminRequest }) {
  const [coupons, setCoupons] = useState<Coupon[]>([])
  const [form, setForm] = useState<CouponForm>(emptyForm)
  const [editingId, setEditingId] = useState<number | null>(null)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')

  async function refresh() {
    setLoading(true)
    try { const result = await request<{ data: Coupon[] }>('coupons'); setCoupons(result.data) }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'تعذر تحميل الكوبونات.') }
    finally { setLoading(false) }
  }

  useEffect(() => { void refresh() }, [request])

  function edit(coupon: Coupon) {
    setEditingId(coupon.id)
    setForm({
      code: coupon.code, type: coupon.type, value: coupon.type === 'percentage' ? String(coupon.value) : String(coupon.value / 100),
      minimum: String(coupon.minimum_subtotal_piastres / 100),
      maximum: coupon.maximum_discount_piastres === null ? '' : String(coupon.maximum_discount_piastres / 100),
      usageLimit: coupon.usage_limit === null ? '' : String(coupon.usage_limit),
      startsAt: toLocalInput(coupon.starts_at), expiresAt: toLocalInput(coupon.expires_at), active: coupon.is_active,
    })
  }

  function reset() { setEditingId(null); setForm(emptyForm) }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); setSaving(true); setError('')
    try {
      const payload = {
        code: form.code.trim().toUpperCase(), type: form.type,
        value: form.type === 'percentage' ? Number(form.value) : Math.round(Number(form.value) * 100),
        minimum_subtotal_piastres: Math.round(Number(form.minimum || 0) * 100),
        maximum_discount_piastres: form.maximum.trim() ? Math.round(Number(form.maximum) * 100) : null,
        usage_limit: form.usageLimit.trim() ? Number(form.usageLimit) : null,
        starts_at: form.startsAt || null, expires_at: form.expiresAt || null, is_active: form.active,
      }
      await request(editingId ? 'coupons/' + editingId : 'coupons', {
        method: editingId ? 'PATCH' : 'POST', body: JSON.stringify(payload),
      })
      reset(); await refresh()
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'تعذر حفظ الكوبون.') }
    finally { setSaving(false) }
  }

  async function toggle(coupon: Coupon) {
    setError('')
    try {
      await request('coupons/' + coupon.id, {
        method: 'PATCH',
        body: JSON.stringify({
          code: coupon.code, type: coupon.type, value: coupon.value,
          minimum_subtotal_piastres: coupon.minimum_subtotal_piastres,
          maximum_discount_piastres: coupon.maximum_discount_piastres,
          usage_limit: coupon.usage_limit, starts_at: coupon.starts_at,
          expires_at: coupon.expires_at, is_active: !coupon.is_active,
        }),
      })
      await refresh()
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'تعذر تغيير حالة الكوبون.') }
  }

  return (
    <section className="admin-panel coupon-manager">
      <div className="admin-section-heading"><div><h2><BadgePercent size={17}/> أكواد الخصم والكوبونات</h2><p>أنشئي أكواد بنسبة أو مبلغ ثابت وحددي شروط الاستخدام والصلاحية.</p></div><button className="admin-refresh" onClick={() => void refresh()}><RefreshCw size={15}/> تحديث</button></div>
      {error && <div className="admin-error" role="alert">{error}</div>}
      <div className="coupon-manager-grid">
        <form className="coupon-form" onSubmit={submit}>
          <h3>{editingId ? 'تعديل كوبون' : 'إنشاء كوبون جديد'}</h3>
          <label>كود الخصم<input required maxLength={40} pattern="[A-Za-z0-9_-]+" value={form.code} onChange={(event) => setForm({ ...form, code: event.target.value.toUpperCase() })} placeholder="مثال: MATRAHAK10"/></label>
          <div className="coupon-form-row">
            <label>نوع الخصم<select value={form.type} onChange={(event) => setForm({ ...form, type: event.target.value as CouponForm['type'] })}><option value="percentage">نسبة مئوية</option><option value="fixed">مبلغ ثابت</option></select></label>
            <label>{form.type === 'percentage' ? 'نسبة الخصم (%)' : 'قيمة الخصم (جنيه)'}<input required type="number" min="1" max={form.type === 'percentage' ? 100 : undefined} step={form.type === 'percentage' ? 1 : 0.01} value={form.value} onChange={(event) => setForm({ ...form, value: event.target.value })}/></label>
          </div>
          <label>الحد الأدنى لقيمة المنتجات (جنيه)<input type="number" min="0" step="0.01" value={form.minimum} onChange={(event) => setForm({ ...form, minimum: event.target.value })}/></label>
          <label>أقصى خصم (جنيه — اختياري)<input type="number" min="0.01" step="0.01" value={form.maximum} onChange={(event) => setForm({ ...form, maximum: event.target.value })}/></label>
          <label>الحد الأقصى لعدد الاستخدامات<input type="number" min="1" step="1" value={form.usageLimit} onChange={(event) => setForm({ ...form, usageLimit: event.target.value })} placeholder="اتركيه فارغًا لاستخدامات غير محدودة"/></label>
          <div className="coupon-form-row"><label>يبدأ في<input type="datetime-local" value={form.startsAt} onChange={(event) => setForm({ ...form, startsAt: event.target.value })}/></label><label>ينتهي في<input type="datetime-local" value={form.expiresAt} onChange={(event) => setForm({ ...form, expiresAt: event.target.value })}/></label></div>
          <label className="coupon-active"><input type="checkbox" checked={form.active} onChange={(event) => setForm({ ...form, active: event.target.checked })}/> الكوبون متاح للاستخدام</label>
          <div className="coupon-form-actions"><button className="primary-button" disabled={saving || !form.code.trim() || !form.value}>{saving ? 'جاري الحفظ...' : editingId ? 'حفظ التعديلات' : <><Plus size={15}/> إنشاء الكوبون</>}</button>{editingId && <button type="button" className="admin-refresh" onClick={reset}>إلغاء</button>}</div>
        </form>
        <div className="coupon-list"><h3>الكوبونات المسجلة ({coupons.length})</h3>
          {loading ? <p className="admin-empty">بنحمّل الكوبونات...</p> : coupons.length === 0 ? <p className="admin-empty">لسه مفيش كوبونات.</p> : coupons.map((coupon) => (
            <article className={'coupon-row ' + (!coupon.is_active ? 'inactive' : '')} key={coupon.id}>
              <div className="coupon-info"><strong>{coupon.code}</strong><small>{coupon.type === 'percentage' ? coupon.value + '% خصم' : money(coupon.value) + ' خصم'} · حد أدنى {money(coupon.minimum_subtotal_piastres)}</small><small>استخدام {coupon.usage_count}{coupon.usage_limit === null ? ' / غير محدود' : ' / ' + coupon.usage_limit} · {coupon.orders_count ?? 0} طلب</small>{coupon.expires_at && <small>ينتهي: {new Date(coupon.expires_at).toLocaleString('ar-EG')}</small>}</div>
              <span className={coupon.is_active ? 'admin-status status-delivered' : 'admin-status'}>{coupon.is_active ? 'مفعّل' : 'متوقف'}</span>
              <div className="coupon-actions"><button aria-label="تعديل الكوبون" onClick={() => edit(coupon)}><Pencil size={14}/></button><button aria-label={coupon.is_active ? 'إيقاف الكوبون' : 'تفعيل الكوبون'} onClick={() => void toggle(coupon)}><Power size={14}/></button></div>
            </article>
          ))}
        </div>
      </div>
    </section>
  )
}
