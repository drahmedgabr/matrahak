import { useEffect, useState, type FormEvent } from 'react'
import { Plus, RefreshCw, Trash2, Power } from 'lucide-react'

type AdminRequest = <T>(path: string, init?: RequestInit) => Promise<T>
type Brand = { id: number; name: string; slug: string; logo_path: string | null; is_active: boolean; products_count?: number }

export function BrandManager({ request }: { request: AdminRequest }) {
  const [brands, setBrands] = useState<Brand[]>([])
  const [saving, setSaving] = useState(false)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  async function refresh() {
    setLoading(true)
    try { const result = await request<{ data: Brand[] }>('brands'); setBrands(result.data) }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'تعذر تحميل البراندات.') }
    finally { setLoading(false) }
  }

  useEffect(() => { void refresh() }, [request])

  async function create(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const element = event.currentTarget
    const form = new FormData(element)
    setSaving(true); setError('')
    try {
      await request('brands', { method: 'POST', body: JSON.stringify({
        name: String(form.get('name')).trim(),
        slug: String(form.get('slug')).trim(),
        logo_path: String(form.get('logo_path') ?? '').trim() || null,
      }) })
      element.reset(); await refresh()
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'تعذر إضافة البراند.') }
    finally { setSaving(false) }
  }

  async function toggle(brand: Brand) {
    setError('')
    try {
      await request('brands/' + brand.id, { method: 'PATCH', body: JSON.stringify({ is_active: !brand.is_active }) })
      await refresh()
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'تعذر تغيير حالة البراند.') }
  }

  async function remove(brand: Brand) {
    if (brand.products_count) { setError('البراند مرتبط بمنتجات؛ عطّليه بدل حذفه أو انقلي المنتجات الأول.'); return }
    if (!window.confirm('متأكدة من حذف البراند؟')) return
    try { await request('brands/' + brand.id, { method: 'DELETE' }); await refresh() }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'تعذر حذف البراند.') }
  }

  return (
    <section className="admin-panel brand-manager">
      <div className="admin-section-heading"><div><h2>إدارة البراندات</h2><p>أضيفي العلامات التجارية واختاريها عند إنشاء المنتج.</p></div><button className="admin-refresh" onClick={() => void refresh()}><RefreshCw size={15}/> تحديث</button></div>
      {error && <div className="admin-error" role="alert">{error}</div>}
      <div className="brand-manager-grid">
        <form className="catalog-form" onSubmit={create}>
          <h3>إضافة براند</h3>
          <label>اسم البراند<input name="name" required maxLength={150}/></label>
          <label>الرابط المختصر (slug)<input name="slug" required pattern="[A-Za-z0-9_-]+" maxLength={180}/></label>
          <label>رابط الشعار (اختياري)<input name="logo_path" type="url" placeholder="https://..."/></label>
          <button className="primary-button" disabled={saving}><Plus size={15}/> {saving ? 'جاري الحفظ...' : 'إضافة البراند'}</button>
        </form>
        <div className="brand-list"><h3>البراندات ({brands.length})</h3>
          {loading ? <p className="admin-empty">بنحمّل البراندات...</p> : brands.length === 0 ? <p className="admin-empty">لسه مفيش براندات.</p> : brands.map((brand) => (
            <article className="brand-row" key={brand.id}>
              {brand.logo_path ? <img src={brand.logo_path} alt="" /> : <span className="brand-placeholder">{brand.name.slice(0, 1)}</span>}
              <div><strong>{brand.name}</strong><small>{brand.slug} · {brand.products_count ?? 0} منتج</small></div>
              <span className={brand.is_active ? 'admin-status status-delivered' : 'admin-status'}>{brand.is_active ? 'نشط' : 'متوقف'}</span>
              <div className="brand-actions"><button aria-label="تفعيل أو إيقاف البراند" onClick={() => void toggle(brand)}><Power size={14}/></button><button aria-label="حذف البراند" disabled={(brand.products_count ?? 0) > 0} onClick={() => void remove(brand)}><Trash2 size={14}/></button></div>
            </article>
          ))}
        </div>
      </div>
    </section>
  )
}
