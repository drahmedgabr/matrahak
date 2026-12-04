import { useCallback, useEffect, useState, type FormEvent } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { KeyRound, LogIn, LogOut, UserRound, UserPlus, Package, ChevronDown } from 'lucide-react'

type Customer = { id: number; name: string; email: string }
type Mode = 'login' | 'register' | 'forgot' | 'reset'

function firstError(payload: any): string {
  const fieldError = payload?.errors ? Object.values(payload.errors).flat()[0] : null
  return fieldError || payload?.message || 'حصلت مشكلة. حاولي تاني.'
}

type CustomerOrder = { order_number: string; status: string; total_piastres: number; created_at: string; items_count: number }
type OrderDetails = CustomerOrder & { subtotal_piastres: number; shipping_piastres: number; discount_piastres: number; items: Array<{ product_name: string; variant_sku: string | null; variant_attributes: Array<{ attribute: string; value: string }>; quantity: number; unit_price_piastres: number; line_total_piastres: number }>; status_history: Array<{ from_status: string | null; to_status: string; created_at: string }> }

const orderStatusLabels: Record<string, string> = {
  pending_confirmation: 'في انتظار التأكيد',
  confirmed: 'تم التأكيد',
  preparing: 'جاري التحضير',
  out_for_delivery: 'جاري التوصيل',
  delivered: 'تم التوصيل',
  cancelled: 'ملغي',
}
const money = (piastres: number) => new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP', maximumFractionDigits: 2 }).format(piastres / 100)

function CustomerOrderHistory({ csrf }: { csrf: string }) {
  const [orders, setOrders] = useState<CustomerOrder[]>([])
  const [selected, setSelected] = useState<OrderDetails | null>(null)
  const [orderNumber, setOrderNumber] = useState('')
  const [phone, setPhone] = useState('')
  const [loadingOrders, setLoadingOrders] = useState(true)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const loadOrders = useCallback(async () => {
    const response = await fetch('/account-api/orders', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    const payload = await response.json().catch(() => null)
    if (!response.ok) throw new Error(firstError(payload))
    setOrders(payload?.data ?? [])
  }, [])

  useEffect(() => {
    let active = true
    fetch('/account-api/orders', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(async response => {
        const payload = await response.json().catch(() => null)
        if (!response.ok) throw new Error(firstError(payload))
        if (active) setOrders(payload?.data ?? [])
      })
      .catch(reason => { if (active) setError(reason instanceof Error ? reason.message : 'تعذر تحميل الطلبات.') })
      .finally(() => { if (active) setLoadingOrders(false) })
    return () => { active = false }
  }, [])

  async function openOrder(number: string) {
    setBusy(true); setError(''); setSelected(null)
    try {
      const response = await fetch('/account-api/orders/' + encodeURIComponent(number), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      const payload = await response.json().catch(() => null)
      if (!response.ok) throw new Error(firstError(payload))
      setSelected(payload.data)
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'تعذر تحميل تفاصيل الطلب.') }
    finally { setBusy(false) }
  }

  async function claimOrder(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true); setError(''); setNotice('')
    try {
      const response = await fetch('/account-api/orders/claim', {
        method: 'POST', credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}) },
        body: JSON.stringify({ order_number: orderNumber.trim(), phone: phone.trim() }),
      })
      const payload = await response.json().catch(() => null)
      if (!response.ok) throw new Error(firstError(payload))
      setNotice(payload.message); setOrderNumber(''); setPhone(''); await loadOrders()
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'تعذر ربط الطلب بالحساب.') }
    finally { setBusy(false) }
  }

  return <section className="account-orders" dir="rtl">
    <div className="account-orders-heading"><span className="account-icon"><Package size={21} /></span><div><h2>طلباتي</h2><p>تابعي حالة طلباتك وتفاصيل كل طلب من هنا.</p></div></div>
    {error && <p className="account-error" role="alert">{error}</p>}
    {notice && <p className="account-notice" role="status">{notice}</p>}
    {loadingOrders ? <p className="account-loading">بنحمّل طلباتك...</p> : orders.length === 0
      ? <div className="account-orders-empty"><Package size={27} /><strong>لسه مفيش طلبات مرتبطة بحسابك</strong><span>لو طلبتي قبل كده كزائرة، اربطي الطلب بحسابك باستخدام رقم الطلب ورقم الموبايل المسجل في الطلب.</span></div>
      : <div className="account-order-list">{orders.map(order => <article className="account-order" key={order.order_number}>
        <div><strong>{order.order_number}</strong><small>{new Date(order.created_at).toLocaleDateString('ar-EG')}</small></div>
        <div><span className={'order-status order-status-' + order.status}>{orderStatusLabels[order.status] ?? order.status}</span><small>{order.items_count} منتج</small></div>
        <strong>{money(order.total_piastres)}</strong>
        <button type="button" className="account-secondary-button" onClick={() => void openOrder(order.order_number)} disabled={busy}>التفاصيل <ChevronDown size={15} /></button>
      </article>)}</div>}
    {selected && <div className="account-order-details">
      <div className="account-orders-heading"><h3>تفاصيل الطلب {selected.order_number}</h3><button className="account-secondary-button" onClick={() => setSelected(null)}>إغلاق</button></div>
      <p>الحالة الحالية: <strong>{orderStatusLabels[selected.status] ?? selected.status}</strong></p>
      {selected.items.map((item, index) => <div className="account-order-line" key={index}><div><strong>{item.product_name}</strong><small>{item.variant_attributes?.map(a => a.attribute + ': ' + a.value).join(' · ')}</small><small>الكمية: {item.quantity}</small></div><strong>{money(item.line_total_piastres)}</strong></div>)}
      <div className="account-order-totals"><span>الإجمالي قبل الشحن</span><strong>{money(selected.subtotal_piastres)}</strong><span>الشحن</span><strong>{money(selected.shipping_piastres)}</strong><span>الخصم</span><strong>{money(selected.discount_piastres)}</strong><span>الإجمالي النهائي</span><strong>{money(selected.total_piastres)}</strong></div>
      <h4>تحديثات حالة الطلب</h4>
      <ol className="account-order-timeline">{selected.status_history.map((entry, index) => <li key={index}><strong>{orderStatusLabels[entry.to_status] ?? entry.to_status}</strong><small>{new Date(entry.created_at).toLocaleString('ar-EG')}</small></li>)}</ol>
    </div>}
    <form className="account-claim-form" onSubmit={claimOrder}>
      <h3>اربط طلب قديم بحسابك</h3>
      <p>اكتبي رقم الطلب ورقم الموبايل اللي استخدمتيه وقت الشراء.</p>
      <label>رقم الطلب<input value={orderNumber} onChange={event => setOrderNumber(event.target.value)} required maxLength={32} dir="ltr" /></label>
      <label>رقم الموبايل<input value={phone} onChange={event => setPhone(event.target.value)} required minLength={8} maxLength={30} dir="ltr" /></label>
      <button className="primary-button" disabled={busy}>{busy ? 'لحظة واحدة...' : 'ربط الطلب بالحساب'}</button>
    </form>
  </section>
}

export function AccountPage() {
  const [params, setParams] = useSearchParams()
  const resetToken = params.get('token') ?? ''
  const resetEmail = params.get('email') ?? ''
  const [mode, setMode] = useState<Mode>(resetToken && resetEmail ? 'reset' : 'login')
  const [csrf, setCsrf] = useState('')
  const [user, setUser] = useState<Customer | null>(null)
  const [name, setName] = useState('')
  const [email, setEmail] = useState(resetEmail)
  const [password, setPassword] = useState('')
  const [passwordConfirmation, setPasswordConfirmation] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [loading, setLoading] = useState(true)

  const request = useCallback(async (path: string, body?: Record<string, string>) => {
    const response = await fetch('/account-api/' + path, {
      method: body ? 'POST' : 'GET',
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        ...(body ? { 'Content-Type': 'application/json' } : {}),
        ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
      },
      ...(body ? { body: JSON.stringify(body) } : {}),
    })
    const payload = await response.json().catch(() => null)
    if (payload?.csrf_token) setCsrf(payload.csrf_token)
    if (!response.ok) throw new Error(firstError(payload))
    return payload
  }, [csrf])

  useEffect(() => {
    let active = true
    async function initialize() {
      try {
        const csrfResponse = await fetch('/account-api/csrf', {
          credentials: 'same-origin',
          headers: { Accept: 'application/json' },
        })
        const csrfPayload = await csrfResponse.json()
        if (!active) return
        setCsrf(csrfPayload.csrf_token)
        const response = await fetch('/account-api/me', {
          credentials: 'same-origin',
          headers: { Accept: 'application/json' },
        })
        if (response.ok) {
          const payload = await response.json()
          if (active) setUser(payload.data)
        }
      } catch {
        if (active) setError('تعذر الاتصال بالمتجر. حاولي تحديث الصفحة.')
      } finally {
        if (active) setLoading(false)
      }
    }
    void initialize()
    return () => { active = false }
  }, [])

  useEffect(() => {
    if (resetToken && resetEmail) {
      setMode('reset')
      setEmail(resetEmail)
    }
  }, [resetToken, resetEmail])

  function switchMode(next: Mode) {
    setMode(next)
    setError('')
    setNotice('')
    setPassword('')
    setPasswordConfirmation('')
    if (next !== 'reset') setParams({})
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setBusy(true)
    setError('')
    setNotice('')
    try {
      if (mode === 'register') {
        const result = await request('register', { name, email, password, password_confirmation: passwordConfirmation })
        setUser(result.data)
        setPassword('')
        setPasswordConfirmation('')
      } else if (mode === 'login') {
        const result = await request('login', { email, password })
        setUser(result.data)
        setPassword('')
      } else if (mode === 'forgot') {
        const result = await request('password/forgot', { email })
        setNotice(result.message)
      } else if (mode === 'reset') {
        const result = await request('password/reset', {
          email,
          token: resetToken,
          password,
          password_confirmation: passwordConfirmation,
        })
        setUser(result.data)
        setNotice(result.message)
        setPassword('')
        setPasswordConfirmation('')
        setParams({})
        setMode('login')
      }
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'حصلت مشكلة. حاولي تاني.')
    } finally {
      setBusy(false)
    }
  }

  async function logout() {
    setBusy(true)
    setError('')
    try {
      await request('logout', {})
      setUser(null)
      setNotice('تم تسجيل الخروج بأمان.')
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'تعذر تسجيل الخروج.')
    } finally {
      setBusy(false)
    }
  }

  if (loading) return <main className="account-page"><p className="account-loading">بنجهز حسابك...</p></main>

  if (user) return (
    <main className="account-page" dir="rtl">
      <section className="account-card account-profile">
        <span className="account-icon"><UserRound size={23} /></span>
        <span className="eyebrow">حساب مطرحك</span>
        <h1>أهلًا يا {user.name}</h1>
        <p>سعداء بوجودك معانا. بيانات حسابك:</p>
        <div className="account-profile-details">
          <span>الاسم</span><strong>{user.name}</strong>
          <span>البريد الإلكتروني</span><strong dir="ltr">{user.email}</strong>
        </div>
        {notice && <p className="account-notice" role="status">{notice}</p>}
        {error && <p className="account-error" role="alert">{error}</p>}
        <CustomerOrderHistory csrf={csrf} />\n        <div className="account-actions">
          <Link className="primary-button" to="/shop">ابدئي التسوق</Link>
          <button className="account-secondary-button" onClick={() => void logout()} disabled={busy}><LogOut size={16} /> تسجيل الخروج</button>
        </div>
        <p className="account-footnote">طلبتي كزائرة قبل كده؟ تقدري تتابعيه من <Link to="/track-order">صفحة متابعة الطلب</Link>.</p>
      </section>
    </main>
  )

  const title = mode === 'register' ? 'إنشاء حساب جديد' : mode === 'forgot' ? 'استعادة كلمة المرور' : mode === 'reset' ? 'اختاري كلمة مرور جديدة' : 'تسجيل الدخول'
  const description = mode === 'register'
    ? 'اعملي حساب عشان توصلي لحسابك بسهولة في زياراتك الجاية.'
    : mode === 'forgot'
      ? 'اكتبي بريدك الإلكتروني وهنبعتلك رابط استعادة لو الحساب مسجل عندنا.'
      : mode === 'reset'
        ? 'اختاري كلمة مرور قوية لا تقل عن 12 حرفًا أو رقمًا.'
        : 'سجلي دخولك عشان تكملي رحلتك مع مطرحك.'

  return (
    <main className="account-page" dir="rtl">
      <section className="account-card">
        <span className="account-icon">{mode === 'register' ? <UserPlus size={23} /> : mode === 'forgot' || mode === 'reset' ? <KeyRound size={23} /> : <LogIn size={23} />}</span>
        <span className="eyebrow">MATRAHAK ACCOUNT</span>
        <h1>{title}</h1>
        <p>{description}</p>
        {error && <div className="account-error" role="alert">{error}</div>}
        {notice && <div className="account-notice" role="status">{notice}</div>}
        <form className="account-form" onSubmit={submit}>
          {mode === 'register' && <label>الاسم بالكامل<input autoComplete="name" value={name} onChange={(event) => setName(event.target.value)} required maxLength={160} /></label>}
          <label>البريد الإلكتروني<input type="email" autoComplete="email" value={email} onChange={(event) => setEmail(event.target.value)} required maxLength={255} dir="ltr" /></label>
          {(mode === 'login' || mode === 'register' || mode === 'reset') && <>
            <label>كلمة المرور<input type="password" autoComplete={mode === 'login' ? 'current-password' : 'new-password'} value={password} onChange={(event) => setPassword(event.target.value)} required minLength={mode === 'login' ? 1 : 12} /></label>
            {(mode === 'register' || mode === 'reset') && <label>تأكيد كلمة المرور<input type="password" autoComplete="new-password" value={passwordConfirmation} onChange={(event) => setPasswordConfirmation(event.target.value)} required minLength={12} /></label>}
          </>}
          <button className="primary-button" disabled={busy}>
            {busy ? 'لحظة واحدة...' : mode === 'register' ? 'إنشاء الحساب' : mode === 'forgot' ? 'إرسال رابط الاستعادة' : mode === 'reset' ? 'حفظ كلمة المرور' : 'تسجيل الدخول'}
          </button>
        </form>
        <div className="account-mode-links">
          {mode === 'login' && <>
            <button onClick={() => switchMode('register')}>لسه معندكيش حساب؟ اعملي حساب</button>
            <button onClick={() => switchMode('forgot')}>نسيتِ كلمة المرور؟</button>
          </>}
          {mode === 'register' && <button onClick={() => switchMode('login')}>عندك حساب بالفعل؟ سجلي دخولك</button>}
          {mode === 'forgot' && <button onClick={() => switchMode('login')}>الرجوع لتسجيل الدخول</button>}
          {mode === 'reset' && <button onClick={() => switchMode('forgot')}>اطلبي رابط استعادة جديد</button>}
        </div>
        <p className="account-footnote">التسجيل اختياري، وتقدري تشتري كزائرة من غير حساب.</p>
      </section>
    </main>
  )
}
