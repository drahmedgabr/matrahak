import { useQuery } from '@tanstack/react-query'
import { useSearchParams, Link } from 'react-router-dom'
import { apiRequest } from '../../lib/api'
import { WishlistButton } from '../wishlist/WishlistButton'

type Product = {
  id: number
  name: string
  slug: string
  short_description: string | null
  image_url: string | null
  price_from_piastres: number | null
  is_demo: boolean
  category: { name: string; slug: string } | null
  brand: { name: string; slug: string } | null
}
type Category = { id: number; name: string; slug: string; products_count: number }
type AttributeFilter = { name: string; slug: string; display_type: string; values: { value: string; value_code: string | null }[] }
type CatalogFilters = { brands: { id: number; name: string; slug: string }[]; attributes: AttributeFilter[] }
type Collection<T> = { data: T[] }
type Paginated<T> = Collection<T> & { current_page: number; last_page: number; total: number }

const price = (value: number) => new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP' }).format(value / 100)
const toPiastres = (value: string) => {
  if (!value.trim()) return ''
  const amount = Number(value)
  return Number.isFinite(amount) && amount >= 0 ? String(Math.round(amount * 100)) : ''
}

export function ShopPage() {
  const [params, setParams] = useSearchParams()
  const category = params.get('category') ?? ''
  const search = params.get('search') ?? ''
  const brand = params.get('brand') ?? ''
  const minPrice = params.get('min_price') ?? ''
  const maxPrice = params.get('max_price') ?? ''
  const sort = params.get('sort') ?? 'newest'
  const page = Number(params.get('page') ?? '1')
  const selectedAttributes = Object.fromEntries(
    [...params.entries()].filter(([key]) => key.startsWith('attributes[')).map(([key, value]) => [key.slice(11, -1), value]),
  )

  const updateParam = (key: string, value: string) => {
    setParams((current) => {
      const next = new URLSearchParams(current)
      if (value) next.set(key, value)
      else next.delete(key)
      next.delete('page')
      return next
    })
  }

  const updatePage = (nextPage: number) => {
    setParams((current) => {
      const next = new URLSearchParams(current)
      next.set('page', String(nextPage))
      return next
    })
  }

  const updateAttribute = (slug: string, value: string) => {
    setParams((current) => {
      const next = new URLSearchParams(current)
      const key = 'attributes[' + slug + ']'
      if (value) next.set(key, value)
      else next.delete(key)
      next.delete('page')
      return next
    })
  }

  const categoriesQuery = useQuery({
    queryKey: ['catalog', 'categories'],
    queryFn: () => apiRequest<Collection<Category>>('categories'),
  })
  const filtersQuery = useQuery({
    queryKey: ['catalog', 'filters'],
    queryFn: () => apiRequest<{ data: CatalogFilters }>('catalog-filters'),
    staleTime: 60_000,
  })
  const productsQuery = useQuery({
    queryKey: ['catalog', 'products', params.toString()],
    queryFn: () => {
      const query = new URLSearchParams({ per_page: '24', page: String(page) })
      for (const [key, value] of params.entries()) query.set(key, value)
      return apiRequest<Paginated<Product>>('products?' + query.toString())
    },
    placeholderData: (previous) => previous,
  })
  const products = productsQuery.data?.data ?? []
  const filters = filtersQuery.data?.data

  return (
    <div className="shop-page">
      <div className="shop-heading">
        <span className="eyebrow">اختاري اللي بتحبيه</span>
        <h1>تسوقي من مطرحك</h1>
        <p>دوري على القطعة اللي تناسب صغيرك، واستخدمي الفلاتر عشان توصليلها أسرع.</p>
      </div>

      <div className="shop-toolbar">
        <label className="search-field">
          <span>بحث عن منتج</span>
          <input value={search} onChange={(event) => updateParam('search', event.target.value)} placeholder="اكتبي اسم المنتج..." />
        </label>
        <div className="shop-categories" aria-label="الأقسام">
          <button type="button" className={!category ? 'filter-chip active' : 'filter-chip'} onClick={() => updateParam('category', '')}>الكل</button>
          {(categoriesQuery.data?.data ?? []).map((item) => (
            <button type="button" key={item.id} className={category === item.slug ? 'filter-chip active' : 'filter-chip'} onClick={() => updateParam('category', item.slug)}>{item.name}</button>
          ))}
        </div>
      </div>

      <section className="catalog-filter-panel" aria-label="تصفية المنتجات">
        <div className="catalog-filter-heading">
          <strong>فلترة وترتيب</strong>
          <button type="button" onClick={() => setParams(category ? { category } : {})}>مسح الفلاتر</button>
        </div>
        <div className="catalog-filter-grid">
          <label>
            <span>الترتيب</span>
            <select value={sort} onChange={(event) => updateParam('sort', event.target.value)}>
              <option value="newest">الأحدث</option>
              <option value="price_asc">السعر: من الأقل للأعلى</option>
              <option value="price_desc">السعر: من الأعلى للأقل</option>
            </select>
          </label>
          <label>
            <span>الماركة</span>
            <select value={brand} onChange={(event) => updateParam('brand', event.target.value)}>
              <option value="">كل الماركات</option>
              {(filters?.brands ?? []).map((item) => <option key={item.id} value={item.slug}>{item.name}</option>)}
            </select>
          </label>
          <label>
            <span>أقل سعر (جنيه)</span>
            <input inputMode="decimal" type="number" min="0" step="0.01" value={minPrice ? (Number(minPrice) / 100).toString() : ''} onChange={(event) => updateParam('min_price', toPiastres(event.target.value))} placeholder="من" />
          </label>
          <label>
            <span>أعلى سعر (جنيه)</span>
            <input inputMode="decimal" type="number" min="0" step="0.01" value={maxPrice ? (Number(maxPrice) / 100).toString() : ''} onChange={(event) => updateParam('max_price', toPiastres(event.target.value))} placeholder="إلى" />
          </label>
          {(filters?.attributes ?? []).map((attribute) => (
            <label key={attribute.slug}>
              <span>{attribute.name}</span>
              <select value={selectedAttributes[attribute.slug] ?? ''} onChange={(event) => updateAttribute(attribute.slug, event.target.value)}>
                <option value="">كل الاختيارات</option>
                {attribute.values.map((item) => <option key={item.value} value={item.value}>{item.value}</option>)}
              </select>
            </label>
          ))}
        </div>
      </section>

      <div className="catalog-results-meta">
        <span>{productsQuery.data ? productsQuery.data.total + ' منتج' : 'بنجهز المنتجات...'}</span>
        {productsQuery.isFetching && <small>بيتم تحديث النتائج...</small>}
      </div>
      {productsQuery.isError && <p className="catalog-message" role="alert">حصلت مشكلة في تحميل المنتجات. حاولي تاني.</p>}
      {!productsQuery.isPending && !productsQuery.isError && products.length === 0 && <p className="catalog-message">مفيش منتجات مطابقة لاختياراتك حاليًا. جربي تغيّري الفلاتر.</p>}
      {products.length > 0 && (
        <div className="product-grid shop-product-grid">
          {products.map((product) => (
            <div className="wishlist-product" key={product.id}>
            <Link className="product-card" to={'/products/' + product.slug}>
              <div className="product-image-wrap">
                {product.image_url ? <img src={product.image_url} alt={product.name} loading="lazy" /> : <div className="product-image-placeholder">مطرحك</div>}
                {product.is_demo && <span className="demo-label">بيانات تجريبية</span>}
              </div>
              <div className="product-card-info">
                {product.category && <small>{product.category.name}</small>}
                <h3>{product.name}</h3>
                {product.short_description && <p>{product.short_description}</p>}
                {product.brand && <small>{product.brand.name}</small>}
                <strong>{product.price_from_piastres !== null ? price(product.price_from_piastres) : 'السعر قريبًا'}</strong>
              </div>
            </Link>
            {!product.is_demo && <WishlistButton slug={product.slug} />}
          </div>
          ))}
        </div>
      )}
      {productsQuery.data && productsQuery.data.last_page > 1 && (
        <nav className="catalog-pagination" aria-label="صفحات المنتجات">
          <button type="button" disabled={page <= 1} onClick={() => updatePage(page - 1)}>السابق</button>
          <span>صفحة {productsQuery.data.current_page} من {productsQuery.data.last_page}</span>
          <button type="button" disabled={page >= productsQuery.data.last_page} onClick={() => updatePage(page + 1)}>التالي</button>
        </nav>
      )}
    </div>
  )
}
