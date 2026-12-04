import { useCallback, useEffect, useState, type FormEvent } from 'react'
import { LogOut, Package, ShoppingBag, Users, Wallet, RefreshCw, Search } from 'lucide-react'
import { CatalogManager } from './CatalogManager'
import { ShippingManager } from './ShippingManager'
import { CouponManager } from './CouponManager'
import { BrandManager } from './BrandManager'
import { StorefrontManager } from './StorefrontManager'

type AdminUser = { id: number; name: string; email: string; role: string }
type AdminOrder = {
  id: number
  order_number: string
  customer_name: string
  phone: string
  city: string
  total_piastres: number
  status: string
  created_at: string | null
  items_count: number
}
type Dashboard = {
  products_count: number
  orders_count: number
  customers_count: number
  revenue_piastres: number
  latest_orders: AdminOrder[]
}
type OrderDetails = AdminOrder & {
  email: string | null
  address: string
  address_details: string | null
  customer_notes: string | null
  shipping_piastres: number
  coupon_code: string | null
  discount_piastres: number
  shipping_governorate: string | null
  shipping_area: string | null
  items: { product_name: string; variant_sku: string; variant_attributes: { attribute: string; value: string }[] | null; quantity: number; unit_price_piastres: number; line_total_piastres: number }[]
  status_history: { from_status: string | null; to_status: string; note: string | null; changed_by: string | null; created_at: string }[]
}
type ApiPage<T> = { data: T[]; current_page: number; last_page: number }

const STATUS_LABELS: Record<string, string> = {
  pending_confirmation: 'في انتظار التأكيد',
  confirmed: 'تم التأكيد',
  preparing: 'جاري التحضير',
  out_for_delivery: 'جاري التوصيل',
  delivered: 'تم التوصيل',
  cancelled: 'ملغي',
}
const STATUSES = Object.entries(STATUS_LABELS)
const money = (value: number) => new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP' }).format(value / 100)

export function AdminPage() {
  const [csrf, setCsrf] = useState('')
  const [user, setUser] = useState<AdminUser | null>(null)
  const [dashboard, setDashboard] = useState<Dashboard | null>(null)
  const [orders, setOrders] = useState<AdminOrder[]>([])
  const [selected, setSelected] = useState<OrderDetails | null>(null)
  const [search, setSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState('')
  const [newStatus, setNewStatus] = useState('')
  const [statusNote, setStatusNote] = useState('')
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [loading, setLoading] = useState(true)
  const canManageOrders = user ? ['super_admin', 'order_manager', 'customer_support'].includes(user.role) : false
  const canManageCatalog = user ? ['super_admin', 'product_manager'].includes(user.role) : false
  const isSuperAdmin = user?.role === 'super_admin'
  const canManageShipping = user ? ['super_admin', 'order_manager'].includes(user.role) : false

  const request = useCallback(async <T,>(path: string, init: RequestInit = {}): Promise<T> => {
    const response = await fetch(`/admin-api/${path}`, {
      ...init,
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        ...(init.body && !(init.body instanceof FormData) ? { 'Content-Type': 'application/json' } : {}),
        ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
        ...init.headers,
      },
    })
    const payload = await response.json().catch(() => null)
    if (!response.ok) throw new Error(payload?.message ?? 'حصلت مشكلة. حاولي تاني.')
    if (payload?.csrf_token) setCsrf(payload.csrf_token)
    return payload as T
  }, [csrf])

  const loadDashboard = useCallback(async () => {
    const result = await request<{ data: Dashboard }>('dashboard')
    setDashboard(result.data)
  }, [request])

  const loadOrders = useCallback(async () => {
    const params = new URLSearchParams()
    if (search.trim()) params.set('search', search.trim())
    if (statusFilter) params.set('status', statusFilter)
    const result = await request<ApiPage<AdminOrder>>(`orders?${params.toString()}`)
    setOrders(result.data)
  }, [request, search, statusFilter])

  const loadOrder = useCallback(async (id: number) => {
    const result = await request<{ data: OrderDetails }>(`orders/${id}`)
    setSelected(result.data)
    setNewStatus(result.data.status)
    setStatusNote('')
  }, [request])

  useEffect(() => {
    let active = true
    async function initialize() {
      try {
        const csrfResult = await fetch('/admin-api/csrf', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        const token = await csrfResult.json()
        if (!active) return
        setCsrf(token.csrf_token)
        const me = await fetch('/admin-api/me', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        if (me.ok) {
          const payload = await me.json()
          if (active) setUser(payload.data)
        }
      } catch {
        if (active) setError('تعذر الاتصال بلوحة الإدارة.')
      } finally {
        if (active) setLoading(false)
      }
    }
    void initialize()
    return () => { active = false }
  }, [])

  useEffect(() => {
    if (!user) return
    void Promise.all([loadDashboard(), ...(canManageOrders ? [loadOrders()] : [])]).catch((reason: Error) => setError(reason.message))
  }, [user, canManageOrders, loadDashboard, loadOrders])

  async function login(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setBusy(true)
    setError('')
    try {
      const result = await request<{ data: AdminUser }>('login', {
        method: 'POST',
        body: JSON.stringify({ email, password }),
      })
      setUser(result.data)
      setPassword('')
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'تعذر تسجيل الدخول.')
    } finally {
      setBusy(false)
    }
  }

  async function logout() {
    try {
      await request('logout', { method: 'POST' })
      setUser(null)
      setDashboard(null)
      setOrders([])
      setSelected(null)
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'تعذر تسجيل الخروج.')
    }
  }

  async function updateStatus() {
    if (!selected) return
    setBusy(true)
    setError('')
    try {
      await request(`orders/${selected.id}/status`, {
        method: 'PATCH',
        body: JSON.stringify({ status: newStatus, note: statusNote || null }),
      })
      await Promise.all([loadOrder(selected.id), loadOrders(), loadDashboard()])
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'تعذر تحديث حالة الطلب.')
    } finally {
      setBusy(false)
    }
  }

  if (loading) return <div className="admin-loading">بنجهز لوحة الإدارة...</div>

  if (!user) return (
    <main className="admin-login-wrap" dir="rtl">
      <form className="admin-login" onSubmit={login}>
        <span className="eyebrow">MATRAHAK MANAGEMENT</span>
        <h1>تسجيل دخول الإدارة</h1>
        <p>الدخول مخصص لفريق إدارة المتجر.</p>
        {error && <div className="admin-error" role="alert">{error}</div>}
        <label>البريد الإلكتروني<input type="email" required autoComplete="username" value={email} onChange={(event) => setEmail(event.target.value)} /></label>
        <label>كلمة المرور<input type="password" required autoComplete="current-password" value={password} onChange={(event) => setPassword(event.target.value)} /></label>
        <button className="primary-button" disabled={busy}>{busy ? 'جاري الدخول...' : 'دخول آمن'}</button>
      </form>
    </main>
  )

  return (
    <main className="admin-shell" dir="rtl">
      <header className="admin-header">
        <div><span className="eyebrow">MATRAHAK ADMIN</span><h1>لوحة الإدارة</h1><p>أهلًا، {user.name}</p></div>
        <button className="admin-logout" onClick={logout}><LogOut size={16} /> تسجيل الخروج</button>
      </header>
      {error && <div className="admin-error" role="alert">{error}</div>}
      {isSuperAdmin && <StorefrontManager request={request} />}
      {canManageCatalog && <BrandManager request={request} />}
      {canManageCatalog && <CatalogManager request={request} />}
      {canManageCatalog && <CouponManager request={request} />}
      {canManageShipping && <ShippingManager request={request} />}
      <section className="admin-kpis">
        <article><Package/><span>المنتجات</span><strong>{dashboard?.products_count ?? '—'}</strong></article>
        <article><ShoppingBag/><span>الطلبات</span><strong>{dashboard?.orders_count ?? '—'}</strong></article>
        <article><Users/><span>العملاء المسجلون</span><strong>{dashboard?.customers_count ?? '—'}</strong></article>
        <article><Wallet/><span>إيراد الطلبات المستلمة</span><strong>{money(dashboard?.revenue_piastres ?? 0)}</strong></article>
      </section>
      {canManageOrders && <section className="admin-panel">
        <div className="admin-section-heading"><div><h2>إدارة الطلبات</h2><p>ابحثي برقم الطلب أو اسم العميل أو رقم الموبايل.</p></div><button className="admin-refresh" onClick={() => void Promise.all([loadOrders(), loadDashboard()])}><RefreshCw size={15}/> تحديث</button></div>
        <div className="admin-filters">
          <label className="admin-search"><Search size={16}/><input placeholder="رقم الطلب، الاسم، الموبايل" value={search} onChange={(event) => setSearch(event.target.value)} onKeyDown={(event) => { if (event.key === 'Enter') void loadOrders() }}/></label>
          <select value={statusFilter} onChange={(event) => setStatusFilter(event.target.value)}><option value="">كل الحالات</option>{STATUSES.map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select>
          <button onClick={() => void loadOrders()}>بحث</button>
        </div>
        <div className="admin-table-wrap">
          <table className="admin-table">
            <thead><tr><th>رقم الطلب</th><th>العميل</th><th>الموبايل</th><th>الإجمالي</th><th>الحالة</th><th>التاريخ</th></tr></thead>
            <tbody>{orders.map((order) => <tr key={order.id} className={selected?.id === order.id ? 'selected' : ''} onClick={() => void loadOrder(order.id)}><td><button className="admin-order-link" onClick={(event) => { event.stopPropagation(); void loadOrder(order.id) }}>{order.order_number}</button></td><td>{order.customer_name}</td><td dir="ltr">{order.phone}</td><td>{money(order.total_piastres)}</td><td><span className={`admin-status status-${order.status}`}>{STATUS_LABELS[order.status] ?? order.status}</span></td><td>{order.created_at ? new Date(order.created_at).toLocaleDateString('ar-EG') : '—'}</td></tr>)}</tbody>
          </table>
          {!orders.length && <p className="admin-empty">مفيش طلبات مطابقة للبحث.</p>}
        </div>
      </section>}
      {selected && (
        <section className="admin-panel admin-order-details">
          <div className="admin-section-heading"><div><h2>تفاصيل {selected.order_number}</h2><p>{selected.customer_name} — {selected.phone}</p></div><button className="admin-close" onClick={() => setSelected(null)}>إغلاق</button></div>
          <div className="admin-customer-data"><span>منطقة التوصيل: {selected.shipping_governorate ?? selected.city} — {selected.shipping_area ?? '—'}</span><span>العنوان: {selected.address} {selected.address_details ?? ''}</span>{selected.email && <span>البريد: {selected.email}</span>}{selected.customer_notes && <span>ملاحظات العميل: {selected.customer_notes}</span>}</div>
          {selected.coupon_code && <div className="admin-customer-data"><span>كود الخصم: {selected.coupon_code}</span><span>قيمة الخصم: {money(selected.discount_piastres)}</span><span>مصاريف الشحن: {money(selected.shipping_piastres)}</span></div>}
          <div className="admin-order-items">{selected.items.map((item, index) => <div key={index}><span>{item.product_name} × {item.quantity}<small>{(item.variant_attributes ?? []).map((attribute) => attribute.value).join(' / ')}</small></span><strong>{money(item.line_total_piastres)}</strong></div>)}</div>
          <div className="admin-status-editor">
            <label>تحديث الحالة<select value={newStatus} onChange={(event) => setNewStatus(event.target.value)}>{STATUSES.map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>
            <label>ملاحظة داخلية (اختياري)<input value={statusNote} onChange={(event) => setStatusNote(event.target.value)} maxLength={2000}/></label>
            <button className="primary-button" disabled={busy || newStatus === selected.status} onClick={() => void updateStatus()}>حفظ الحالة</button>
          </div>
          <h3>سجل تغييرات الحالة</h3>
          <ol className="admin-history">{selected.status_history.map((history, index) => <li key={index}><strong>{STATUS_LABELS[history.to_status] ?? history.to_status}</strong><span>{history.changed_by ?? 'النظام'} — {new Date(history.created_at).toLocaleString('ar-EG')}</span>{history.note && <small>{history.note}</small>}</li>)}</ol>
        </section>
      )}
      <footer className="admin-footer">إيراد لوحة الإدارة بيحسب الطلبات اللي وصلت لحالة «تم التوصيل» فقط.</footer>
    </main>
  )
}
