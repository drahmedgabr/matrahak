import { Link, Outlet } from 'react-router-dom'
import { ShoppingBag, PackageSearch } from 'lucide-react'
import { useCart } from '../features/cart/CartContext'

export function StoreLayout() {
  const { itemCount } = useCart()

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
          <Link to="/shop">تسوقي حسب القسم</Link>
          <Link to="/track-order">تتبعي طلبك</Link>
        </nav>
        <Link className="header-cart-link" to="/cart" aria-label={`سلة التسوق، ${itemCount} منتجات`}>
          <ShoppingBag size={19} /><span>السلة</span><b>{itemCount}</b>
        </Link>
      </header>
      <main><Outlet /></main>
      <footer className="site-footer">
        <div className="footer-brand"><span className="brand-mark">م</span><strong>مطرحك</strong></div>
        <p>كل اللي بتحبيه لصغيرك… في مكان واحد.</p>
        <Link className="footer-track-link" to="/track-order"><PackageSearch size={15}/> متابعة الطلب</Link>
        <small>© {new Date().getFullYear()} MATRAHAK. جميع الحقوق محفوظة.</small>
      </footer>
    </div>
  )
}
