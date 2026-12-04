import { useEffect, useState, type FormEvent } from 'react'
import { MapPin, Plus, RefreshCw, Pencil, Power } from 'lucide-react'

type AdminRequest = <T>(path: string, init?: RequestInit) => Promise<T>
type ShippingZone = { id: number; governorate: string; area: string; fee_piastres: number; free_shipping_threshold_piastres: number | null; estimated_days: number; is_active: boolean; sort_order: number; orders_count?: number }
type ZoneForm = { governorate: string; area: string; fee: string; freeThreshold: string; estimatedDays: string; sortOrder: string; isActive: boolean }
type ZoneResponse = { data: ShippingZone[] }
const emptyForm: ZoneForm = { governorate: '', area: '', fee: '', freeThreshold: '', estimatedDays: '3', sortOrder: '0', isActive: true }
const money = (value: number) => new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP' }).format(value / 100)

export function ShippingManager({ request }: { request: AdminRequest }) {
  const [zones, setZones] = useState<ShippingZone[]>([])
  const [form, setForm] = useState<ZoneForm>(emptyForm)
  const [editingId, setEditingId] = useState<number | null>(null)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')

  async function refresh() {
    setLoading(true)
    try { const result = await request<ZoneResponse>('shipping-zones'); setZones(result.data) }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'تعذر تحميل مناطق الشحن.') }
    finally { setLoading(false) }
  }

  useEffect(() => { void refresh() }, [request])

  function edit(zone: ShippingZone) {
    setEditingId(zone.id)
    setForm({ governorate: zone.governorate, area: zone.area, fee: String(zone.fee_piastres / 100), freeThreshold: zone.free_shipping_threshold_piastres === null ? '' : String(zone.free_shipping_threshold_piastres / 100), estimatedDays: String(zone.estimated_days), sortOrder: String(zone.sort_order), isActive: zone.is_active })
  }

  function reset() { setEditingId(null); setForm(emptyForm) }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); setSaving(true); setError('')
    try {
      const payload = { governorate: form.governorate.trim(), area: form.area.trim(), fee_piastres: Math.round(Number(form.fee) * 100), free_shipping_threshold_piastres: form.freeThreshold.trim() ? Math.round(Number(form.freeThreshold) * 100) : null, estimated_days: Number(form.estimatedDays), sort_order: Number(form.sortOrder), is_active: form.isActive }
      await request(editingId ? 'shipping-zones/' + editingId : 'shipping-zones', { method: editingId ? 'PATCH' : 'POST', body: JSON.stringify(payload) })
      reset(); await refresh()
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'تعذر حفظ منطقة الشحن.') }
    finally { setSaving(false) }
  }

  async function toggle(zone: ShippingZone) {
    setError('')
    try {
      await request('shipping-zones/' + zone.id, { method: 'PATCH', body: JSON.stringify({ governorate: zone.governorate, area: zone.area, fee_piastres: zone.fee_piastres, free_shipping_threshold_piastres: zone.free_shipping_threshold_piastres, estimated_days: zone.estimated_days, sort_order: zone.sort_order, is_active: !zone.is_active }) })
      await refresh()
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'تعذر تغيير حالة المنطقة.') }
  }

  return (
    <section className="admin-panel shipping-manager">
      <div className="admin-section-heading"><div><h2><MapPin size={17}/> مناطق الشحن والتوصيل</h2><p>حددي المحافظة والمنطقة وسعر التوصيل وشرط الشحن المجاني.</p></div><button className="admin-refresh" onClick={() => void refresh()}><RefreshCw size={15}/> تحديث</button></div>
      {error && <div className="admin-error" role="alert">{error}</div>}
      <div className="shipping-manager-grid">
        <form className="shipping-form" onSubmit={submit}>
          <h3>{editingId ? 'تعديل منطقة' : 'إضافة منطقة جديدة'}</h3>
          <label>المحافظة<input required maxLength={120} value={form.governorate} onChange={(event) => setForm({ ...form, governorate: event.target.value })} placeholder="مثال: الغربية"/></label>
          <label>المنطقة / المركز<input required maxLength={160} value={form.area} onChange={(event) => setForm({ ...form, area: event.target.value })} placeholder="مثال: المحلة الكبرى"/></label>
          <label>مصاريف التوصيل (جنيه)<input required type="number" min="0" step="0.01" value={form.fee} onChange={(event) => setForm({ ...form, fee: event.target.value })}/></label>
          <label>الشحن المجاني عند طلب بقيمة (اختياري)<input type="number" min="0.01" step="0.01" value={form.freeThreshold} onChange={(event) => setForm({ ...form, freeThreshold: event.target.value })}/></label>
          <div className="shipping-form-row"><label>مدة التوصيل (يوم)<input required type="number" min="1" max="30" value={form.estimatedDays} onChange={(event) => setForm({ ...form, estimatedDays: event.target.value })}/></label><label>ترتيب العرض<input required type="number" min="0" value={form.sortOrder} onChange={(event) => setForm({ ...form, sortOrder: event.target.value })}/></label></div>
          <label className="shipping-active"><input type="checkbox" checked={form.isActive} onChange={(event) => setForm({ ...form, isActive: event.target.checked })}/> المنطقة متاحة للطلب</label>
          <div className="shipping-form-actions"><button className="primary-button" disabled={saving || !form.governorate.trim() || !form.area.trim() || form.fee === ''}>{saving ? 'جاري الحفظ...' : editingId ? 'حفظ التعديلات' : <><Plus size={15}/> إضافة المنطقة</>}</button>{editingId && <button type="button" className="admin-refresh" onClick={reset}>إلغاء</button>}</div>
        </form>
        <div className="shipping-zone-list"><h3>المناطق المسجلة ({zones.length})</h3>
          {loading ? <p className="admin-empty">بنحمّل المناطق...</p> : zones.length === 0 ? <p className="admin-empty">لسه مفيش مناطق شحن. أضيفي أول منطقة من النموذج.</p> : zones.map((zone) => (
            <article className={'shipping-zone-row ' + (!zone.is_active ? 'inactive' : '')} key={zone.id}>
              <div className="shipping-zone-info"><strong>{zone.governorate} — {zone.area}</strong><small>{money(zone.fee_piastres)} توصيل · {zone.estimated_days} أيام · {zone.orders_count ?? 0} طلب</small>{zone.free_shipping_threshold_piastres !== null && <small>شحن مجاني من {money(zone.free_shipping_threshold_piastres)}</small>}</div>
              <span className={zone.is_active ? 'admin-status status-delivered' : 'admin-status'}>{zone.is_active ? 'متاحة' : 'متوقفة'}</span>
              <div className="shipping-zone-actions"><button aria-label="تعديل المنطقة" onClick={() => edit(zone)}><Pencil size={14}/></button><button aria-label={zone.is_active ? 'إيقاف المنطقة' : 'تفعيل المنطقة'} onClick={() => void toggle(zone)}><Power size={14}/></button></div>
            </article>
          ))}
        </div>
      </div>
    </section>
  )
}