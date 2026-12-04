import { useCallback, useEffect, useState, type FormEvent } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { KeyRound, LogIn, LogOut, UserRound, UserPlus } from 'lucide-react'
import { CustomerOrders } from './CustomerOrders'
import { CustomerOrders } from './CustomerOrders'

type Customer = { id: number; name: string; email: string }
type Mode = 'login' | 'register' | 'forgot' | 'reset'

function firstError(payload: any): string {
  const fieldError = payload?.errors ? Object.values(payload.errors).flat()[0] : null
  return fieldError || payload?.message || 'حصلت مشكلة. حاولي تاني.'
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
        <CustomerOrders />
        <CustomerOrders />
        <div className="account-actions">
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
