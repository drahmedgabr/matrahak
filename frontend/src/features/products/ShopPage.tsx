import { useQuery } from '@tanstack/react-query'
import { useSearchParams, Link } from 'react-router-dom'
import { apiRequest } from '../../lib/api'

type Product = {
  id: number
  name: string
  slug: string
  short_description: string | null
  image_url: string | null
  price_from_piastres: number | null
  is_demo: boolean
  category: { name: string; slug: string } | null
}
type Category = { id: number; name: string; slug: string; products_count: number }
type Collection<T> = { data: T[] }
type Paginated<T> = Collection<T> & { current_page: number; last_page: number; total: number }

const price = (value: number) => new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP' }).format(value / 100)

export function ShopPage() {
  const [params, setParams] = useSearchParams()
  const category = params.get('category') ?? ''
  const search = params.get('search') ?? ''
  const categoriesQuery = useQuery({ queryKey: ['catalog', 'categories'], queryFn: () => apiRequest<Collection<Category>>('categories') })
  const productsQuery = useQuery({
    queryKey: ['catalog', 'products', category, search],
    queryFn: () => {
      const query = new URLSearchParams({ per_page: '24' })
      if (category) query.set('category', category)
      if (search) query.set('search', search)
      return apiRequest<Paginated<Product>>(`products?${query.toString()}`)
    },
  })
  const products = productsQuery.data?.data ?? []

  return (
    <div className="shop-page">
      <div className="shop-heading">
        <span className="eyebrow">اختاري اللي بتحبيه</span>
        <h1>تسوقي من مطرحك</h1>
        <p>اختاري القسم المناسب واكتشفي تشكيلتنا.</p>
      </div>
      <div className="shop-toolbar">
        <label className="search-field">
          <span>بحث عن منتج</span>
          <input value={search} onChange={(event) => {
            const value = event.target.value
            setParams((current) => {
            const next = new URLSearchParams(current)
            value ? next.set('search', value) : next.delete('search')
            return next
          })
          }} placeholder="اكتبي اسم المنتج..." />
        </label>
        <div className="shop-categories">
          <button className={!category ? 'filter-chip active' : 'filter-chip'} onClick={() => setParams((current) => { const next = new URLSearchParams(current); next.delete('category'); return next })}>الكل</button>
          {(categoriesQuery.data?.data ?? []).map((item) => (
            <button key={item.id} className={category === item.slug ? 'filter-chip active' : 'filter-chip'} onClick={() => setParams((current) => { const next = new URLSearchParams(current); next.set('category', item.slug); return next })}>{item.name}</button>
          ))}
        </div>
      </div>

      {productsQuery.isPending && <p className="catalog-message">بنحمّل المنتجات...</p>}
      {productsQuery.isError && <p className="catalog-message">حصلت مشكلة في تحميل المنتجات. حاولي تاني.</p>}
      {!productsQuery.isPending && !productsQuery.isError && products.length === 0 && <p className="catalog-message">مفيش منتجات في القسم ده حاليًا.</p>}
      {products.length > 0 && (
        <div className="product-grid shop-product-grid">
          {products.map((product) => (
            <Link className="product-card" to={`/products/${product.slug}`} key={product.id}>
              <div className="product-image-wrap">
                {product.image_url ? <img src={product.image_url} alt={product.name} loading="lazy" /> : <div className="product-image-placeholder">مطرحك</div>}
                {product.is_demo && <span className="demo-label">بيانات تجريبية</span>}
              </div>
              <div className="product-card-info">
                {product.category && <small>{product.category.name}</small>}
                <h3>{product.name}</h3>
                {product.short_description && <p>{product.short_description}</p>}
                <strong>{product.price_from_piastres !== null ? price(product.price_from_piastres) : 'السعر قريبًا'}</strong>
              </div>
            </Link>
          ))}
        </div>
      )}
    </div>
  )
}
