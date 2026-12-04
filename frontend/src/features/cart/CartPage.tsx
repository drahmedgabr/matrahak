import { Link } from 'react-router-dom'
import { Minus, Plus, Trash2 } from 'lucide-react'
import { useCart } from './CartContext'

const money = (value: number) => new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP' }).format(value / 100)

export function CartPage() {
  const { items, subtotalPiastres, updateQuantity, removeItem } = useCart()

  if (!items.length) return (
    <div className="page-state">
      <span className="empty-cart-icon">🛍️</span>
      <h1>السلة لسه فاضية</h1>
      <p>اختاري المنتجات اللي عجبتك وهنحتفظ بيها هنا.</p>
      <Link className="primary-button" to="/shop">ابدئي التسوق</Link>
    </div>
  )

  const hasDemoItems = items.some((item) => item.isDemo)

  return (
    <div className="cart-page">
      <div className="shop-heading"><span className="eyebrow">خطوة كمان وتكملي</span><h1>سلة التسوق</h1><p>{items.length} منتج في سلتك</p></div>
      {hasDemoItems && <div className="demo-notice">في السلة منتجات تجريبية. المنتجات دي للعرض فقط ومش متاحة لإرسال طلب حقيقي.</div>}
      <div className="cart-layout">
        <section className="cart-lines">
          {items.map((item) => (
            <article className="cart-line" key={item.variantId}>
              <Link to={`/products/${item.productSlug}`} className="cart-line-image">
                {item.imageUrl ? <img src={item.imageUrl} alt={item.productName} /> : <span>مطرحك</span>}
              </Link>
              <div className="cart-line-info">
                <Link to={`/products/${item.productSlug}`}><h2>{item.productName}</h2></Link>
                <p>{item.attributes.map((attribute) => attribute.value).join(' · ')}</p>
                {item.isDemo && <small className="demo-inline">بيانات تجريبية</small>}
                <strong>{money(item.unitPricePiastres)}</strong>
                <div className="cart-line-actions">
                  <div className="quantity-control">
                    <button aria-label="تقليل الكمية" onClick={() => updateQuantity(item.variantId, item.quantity - 1)}><Minus size={13} /></button>
                    <span>{item.quantity}</span>
                    <button aria-label="زيادة الكمية" onClick={() => updateQuantity(item.variantId, item.quantity + 1)} disabled={item.quantity >= 10}><Plus size={13} /></button>
                  </div>
                  <button className="remove-line" onClick={() => removeItem(item.variantId)}><Trash2 size={14} /> حذف</button>
                </div>
              </div>
              <strong className="cart-line-total">{money(item.unitPricePiastres * item.quantity)}</strong>
            </article>
          ))}
        </section>
        <aside className="cart-summary">
          <h2>ملخص الطلب</h2>
          <div><span>قيمة المنتجات</span><strong>{money(subtotalPiastres)}</strong></div>
          <div><span>التوصيل</span><strong>يتحدد عند التأكيد</strong></div>
          <div className="summary-total"><span>الإجمالي المبدئي</span><strong>{money(subtotalPiastres)}</strong></div>
          <p>مصاريف التوصيل والتوفر النهائي هيتأكدوا معاكي قبل اعتماد الطلب.</p>
          <Link className="primary-button checkout-button" to="/checkout">كمّلي بيانات الطلب</Link>
          <Link className="continue-shopping" to="/shop">متابعة التسوق</Link>
        </aside>
      </div>
    </div>
  )
}
