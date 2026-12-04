import { useQuery } from '@tanstack/react-query'
import { Link, Navigate } from 'react-router-dom'
import { Heart, ShoppingBag } from 'lucide-react'
import { WishlistButton } from './WishlistButton'

type Product = {
  id: number
  name: string
  slug: string
  short_description: string | null
  image_url: string | null
  price_from_piastres: number | null
  category: { name: string; slug: string } | null
  brand: { name: string; slug: string } | null
}
type WishlistResponse = { data: Product[] }

const price = (value: number) => new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP' }).format(value / 100)

export function WishlistPage() {
  const account = useQuery({
    queryKey: ['customer-session'],
    queryFn: async () => {
      const response = await fetch('/account-api/me', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      if (!response.ok) return null
      return response.json()
    },
    retry: false,
  })
  const wishlist = useQuery({
    queryKey: ['customer-wishlist'],
    queryFn: async () => {
      const response = await fetch('/account-api/wishlist', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      if (!response.ok) throw new Error('تعذر تحميل المفضلة')
      return response.json() as Promise<WishlistResponse>
    },
    enabled: Boolean(account.data),
  })

  if (account.isPending) return <div className="page-state">بنحمّل المفضلة...</div>
  if (!account.data) return <Navigate to="/account" replace />
  const products = wishlist.data?.data ?? []

  return (
    <div className="wishlist-page" dir="rtl">
      <div className="shop-heading">
        <span className="eyebrow"><Heart size={14} /> اختياراتك المحفوظة</span>
        <h1>قائمة المفضلة</h1>
        <p>كل القطع اللي عجبتك هتلاقيها هنا، وتقدري ترجعي لها في أي وقت.</p>
      </div>
      {wishlist.isPending && <p className="catalog-message">بنحمّل المنتجات المحفوظة...</p>}
      {wishlist.isError && <p className="catalog-message" role="alert">حصلت مشكلة في تحميل المفضلة. حاولي تاني.</p>}
      {!wishlist.isPending && !wishlist.isError && products.length === 0 && (
        <div className="wishlist-empty">
          <Heart size={34} />
          <h2>لسه مفيش منتجات في المفضلة</h2>
          <p>لما تعجبك قطعة، اضغطي على علامة القلب عشان تحفظيها هنا.</p>
          <Link className="primary-button" to="/shop"><ShoppingBag size={16} /> ابدئي التسوق</Link>
        </div>
      )}
      {products.length > 0 && (
        <div className="product-grid shop-product-grid">
          {products.map((product) => (
            <div className="wishlist-product" key={product.id}>
              <Link className="product-card" to={'/products/' + product.slug}>
                <div className="product-image-wrap">
                  {product.image_url ? <img src={product.image_url} alt={product.name} loading="lazy" /> : <div className="product-image-placeholder">مطرحك</div>}
                </div>
                <div className="product-card-info">
                  {product.category && <small>{product.category.name}</small>}
                  <h3>{product.name}</h3>
                  {product.short_description && <p>{product.short_description}</p>}
                  {product.brand && <small>{product.brand.name}</small>}
                  <strong>{product.price_from_piastres !== null ? price(product.price_from_piastres) : 'السعر قريبًا'}</strong>
                </div>
              </Link>
              <WishlistButton slug={product.slug} />
            </div>
          ))}
        </div>
      )}
    </div>
  )
}
