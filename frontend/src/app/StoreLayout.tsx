import { Link, Outlet } from 'react-router-dom'
import { ShoppingBag, PackageSearch, Heart } from 'lucide-react'
import { useCart } from '../features/cart/CartContext'
import { useQuery } from '@tanstack/react-query'
import { apiRequest } from '../lib/api'

type StorefrontData = { settings: Record<string, string | null>; banners: { id: number; title: string; subtitle: string | null; image_url: string; image_alt: string | null; cta_label: string | null; cta_url: string | null }[] }

export function StoreLayout() {
  const { itemCount } = useCart()
  const storefront = useQuery({ queryKey: ['storefront'], queryFn: () => apiRequest<{ data: StorefrontData }>('storefront'), staleTime: 60_000 })
  const settings = storefront.data?.data.settings ?? {}
  const storeName = settings.store_name || 'مطرحك'
  const whatsapp = (settings.whatsapp_number || '').replace(/\D/g, '')
  const announcement = settings.announcement_text === undefined ? 'اختيارات حلوة لصغيرك… وتوصيل لحد باب البيت' : settings.announcement_text

  return (
    <div className="site-shell">
      {announcement && <div className="announcement">{announcement}</div>}
      <header className="site-header">
        <Link className="brand" to="/" aria-label={`${storeName} — الرئيسية`}>
          <span className="brand-mark">م</span>
          <span><strong>{storeName}</strong><small>MATRAHAK</small></span>
        </Link>

        <nav className="desktop-nav" aria-label="القائمة الرئيسية">
          <Link to="/">الرئيسية</Link>
          <Link to="/shop">تسوقي حسب القسم</Link>
          <Link to="/track-order">تتبعي طلبك</Link>
          <Link to="/account">حسابي</Link>
          <Link to="/wishlist"><Heart size={14} /> المفضلة</Link>
        </nav>
        <Link className="header-cart-link" to="/cart" aria-label={`سلة التسوق، ${itemCount} منتجات`}>
          <ShoppingBag size={19} /><span>السلة</span><b>{itemCount}</b>
        </Link>
      </header>
      <main><Outlet /></main>
      <footer className="site-footer">
        <div className="footer-brand"><span className="brand-mark">م</span><strong>{storeName}</strong></div>
        <p>{settings.store_tagline || 'كل اللي بتحبيه لصغيرك… في مكان واحد.'}</p>
        {settings.contact_phone && <p>خدمة العملاء: <a href={`tel:${settings.contact_phone}`}>{settings.contact_phone}</a></p>}
        {whatsapp && <a className="footer-track-link" href={`https://wa.me/${whatsapp}`} target="_blank" rel="noreferrer">تواصلي معانا على واتساب</a>}
        <div className="footer-social-links">{settings.instagram_url && <a href={settings.instagram_url} target="_blank" rel="noreferrer">إنستجرام</a>}{settings.facebook_url && <a href={settings.facebook_url} target="_blank" rel="noreferrer">فيسبوك</a>}</div>
        <Link className="footer-track-link" to="/track-order"><PackageSearch size={15}/> متابعة الطلب</Link>
        <small>© {new Date().getFullYear()} MATRAHAK. جميع الحقوق محفوظة.</small>
      </footer>
    </div>
  )
}
