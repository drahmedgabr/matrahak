import { useEffect, useState, type FormEvent } from 'react'
import { Megaphone, Plus, RefreshCw, Trash2, Power, Save } from 'lucide-react'

type AdminRequest = <T>(path: string, init?: RequestInit) => Promise<T>
type Settings = Record<string, string | null>
type Banner = {
  id: number; title: string; subtitle: string | null; image_url: string; image_alt: string | null
  cta_label: string | null; cta_url: string | null; sort_order: number
  starts_at: string | null; ends_at: string | null; is_active: boolean
}
const settingFields: { key: string; label: string; placeholder?: string }[] = [
  { key: 'store_name', label: 'اسم المتجر' },
  { key: 'store_tagline', label: 'الوصف المختصر' },
  { key: 'contact_phone', label: 'رقم خدمة العملاء' },
  { key: 'whatsapp_number', label: 'رقم واتساب' },
  { key: 'contact_email', label: 'البريد الإلكتروني' },
  { key: 'announcement_text', label: 'شريط الإعلان أعلى الموقع' },
  { key: 'instagram_url', label: 'رابط إنستجرام', placeholder: 'https://instagram.com/...' },
  { key: 'facebook_url', label: 'رابط فيسبوك', placeholder: 'https://facebook.com/...' },
]

export function StorefrontManager({ request }: { request: AdminRequest }) {
  const [settings, setSettings] = useState<Settings>({})
  const [banners, setBanners] = useState<Banner[]>([])
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  async function refresh() {
    setLoading(true); setError('')
    try {
      const [settingsResult, bannersResult] = await Promise.all([
        request<{ data: Settings }>('storefront/settings'),
        request<{ data: Banner[] }>('storefront/banners'),
      ])
      setSettings(settingsResult.data)
      setBanners(bannersResult.data)
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'تعذر تحميل إعدادات المتجر.') }
    finally { setLoading(false) }
  }

  useEffect(() => { void refresh() }, [request])

  async function saveSettings(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); setSaving(true); setError(''); setNotice('')
    try {
      await request('storefront/settings', { method: 'PUT', body: JSON.stringify({ settings }) })
      setNotice('تم حفظ إعدادات المتجر.')
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'تعذر حفظ الإعدادات.') }
    finally { setSaving(false) }
  }

  async function createBanner(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const element = event.currentTarget
    const form = new FormData(element)
    setSaving(true); setError(''); setNotice('')
    try {
      await request('storefront/banners', { method: 'POST', body: JSON.stringify({
        title: String(form.get('title')).trim(),
        subtitle: String(form.get('subtitle') ?? '').trim() || null,
        image_url: String(form.get('image_url')).trim(),
        image_alt: String(form.get('image_alt') ?? '').trim() || null,
        cta_label: String(form.get('cta_label') ?? '').trim() || null,
        cta_url: String(form.get('cta_url') ?? '').trim() || null,
        sort_order: Number(form.get('sort_order') || 0),
        starts_at: String(form.get('starts_at') ?? '') || null,
        ends_at: String(form.get('ends_at') ?? '') || null,
      }) })
      element.reset(); await refresh(); setNotice('تمت إضافة البانر.')
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'تعذر إضافة البانر.') }
    finally { setSaving(false) }
  }

  async function toggleBanner(banner: Banner) {
    setError('')
    try { await request('storefront/banners/' + banner.id, { method: 'PATCH', body: JSON.stringify({ is_active: !banner.is_active }) }); await refresh() }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'تعذر تغيير حالة البانر.') }
  }

  async function deleteBanner(banner: Banner) {
    if (!window.confirm('متأكدة من حذف البانر؟')) return
    try { await request('storefront/banners/' + banner.id, { method: 'DELETE' }); await refresh() }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'تعذر حذف البانر.') }
  }

  return (
    <section className="admin-panel storefront-manager">
      <div className="admin-section-heading"><div><h2><Megaphone size={17}/> إعدادات المتجر والبنرات</h2><p>بيانات التواصل وشريط الإعلان ومحتوى الواجهة الرئيسية.</p></div><button className="admin-refresh" onClick={() => void refresh()}><RefreshCw size={15}/> تحديث</button></div>
      {error && <div className="admin-error" role="alert">{error}</div>}
      {notice && <div className="storefront-notice" role="status">{notice}</div>}
      {loading ? <p className="admin-empty">بنحمّل إعدادات المتجر...</p> : <>
        <form className="store-settings-form" onSubmit={saveSettings}>
          <h3>بيانات المتجر والتواصل</h3>
          <div className="store-settings-grid">
            {settingFields.map((field) => <label key={field.key}>{field.label}<input value={settings[field.key] ?? ''} placeholder={field.placeholder} onChange={(event) => setSettings((current) => ({ ...current, [field.key]: event.target.value }))}/></label>)}
          </div>
          <button className="primary-button" disabled={saving}><Save size={15}/> {saving ? 'جاري الحفظ...' : 'حفظ الإعدادات'}</button>
        </form>
        <div className="banner-admin-layout">
          <form className="catalog-form banner-form" onSubmit={createBanner}>
            <h3>إضافة بانر للواجهة</h3>
            <label>العنوان<input name="title" required maxLength={180}/></label>
            <label>النص المساعد<input name="subtitle" maxLength={500}/></label>
            <label>رابط الصورة<input name="image_url" type="url" required placeholder="https://..."/></label>
            <label>وصف الصورة<input name="image_alt" maxLength={255}/></label>
            <div className="catalog-inline-fields"><label>نص الزر<input name="cta_label" maxLength={80} placeholder="تسوقي الآن"/></label><label>رابط الزر<input name="cta_url" placeholder="/shop"/></label></div>
            <div className="catalog-inline-fields"><label>ترتيب العرض<input name="sort_order" type="number" min="0" defaultValue="0"/></label><label>يبدأ في<input name="starts_at" type="datetime-local"/></label></div>
            <label>ينتهي في<input name="ends_at" type="datetime-local"/></label>
            <button className="primary-button" disabled={saving}><Plus size={15}/> إضافة البانر</button>
          </form>
          <div className="banner-list"><h3>البانرات ({banners.length})</h3>
            {banners.length === 0 ? <p className="admin-empty">لسه مفيش بانرات مضافة.</p> : banners.map((banner) => <article className="banner-row" key={banner.id}>
              <img src={banner.image_url} alt={banner.image_alt ?? banner.title}/>
              <div><strong>{banner.title}</strong>{banner.subtitle && <small>{banner.subtitle}</small>}<small>ترتيب العرض: {banner.sort_order}{banner.ends_at ? ' · ينتهي ' + new Date(banner.ends_at).toLocaleDateString('ar-EG') : ''}</small></div>
              <span className={banner.is_active ? 'admin-status status-delivered' : 'admin-status'}>{banner.is_active ? 'نشط' : 'متوقف'}</span>
              <div className="banner-actions"><button aria-label="تفعيل أو إيقاف البانر" onClick={() => void toggleBanner(banner)}><Power size={14}/></button><button aria-label="حذف البانر" onClick={() => void deleteBanner(banner)}><Trash2 size={14}/></button></div>
            </article>)}
          </div>
        </div>
      </>}
    </section>
  )
}
