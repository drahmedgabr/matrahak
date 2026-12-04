import { Heart, Search, ShoppingBag, UserRound } from 'lucide-react'
import { Link, Outlet } from 'react-router-dom'

export function StoreLayout() {
  return (
    <div className="site-shell">
      <div className="announcement">اختيارات حلوة لصغيرك… وتوصيل لحد باب البيت</div>
      <header className="site-header">
        <Link className="brand" to="/" aria-label="مطرحك — الرئيسية">
          <span className="brand-mark">م</span>
          <span><strong>مطرحك</strong><small>MATRAHAK</small></span>
        </Link>

        <nav className="desktop-nav" aria-label="القائمة الرئيسية">
          <Link to="/">الرئيسية</Link>
          <a href="#categories">تسوقي حسب القسم</a>
          <a href="#new-arrivals">وصل حديثًا</a>
          <a href="#offers">العروض</a>
        </nav>

        <div className="header-actions">
          <button className="icon-button" aria-label="بحث"><Search size={20} /></button>
          <button className="icon-button" aria-label="المفضلة"><Heart size={20} /></button>
          <button className="icon-button" aria-label="حسابي"><UserRound size={20} /></button>
          <button className="cart-button" aria-label="سلة المشتريات"><ShoppingBag size={19} /><span>السلة</span><b>0</b></button>
        </div>
      </header>
      <main><Outlet /></main>
      <footer className="site-footer">
        <div className="footer-brand"><span className="brand-mark">م</span><strong>مطرحك</strong></div>
        <p>كل اللي بتحبيه لصغيرك… في مكان واحد.</p>
        <small>© {new Date().getFullYear()} MATRAHAK. جميع الحقوق محفوظة.</small>
      </footer>
    </div>
  )
}
