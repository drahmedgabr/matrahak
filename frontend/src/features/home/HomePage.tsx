import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { ArrowLeft, Sparkles } from 'lucide-react'
import { apiRequest } from '../../lib/api'

type Category = {
  id: number
  name: string
  slug: string
  products_count: number
}

type Product = {
  id: number
  name: string
  slug: string
  short_description: string | null
  image_url: string | null
  price_from_piastres: number | null
  is_demo: boolean
  is_featured: boolean
  category: { name: string; slug: string } | null
}

type Banner = { id: number; title: string; subtitle: string | null; image_url: string; image_alt: string | null; cta_label: string | null; cta_url: string | null }
type StorefrontData = { settings: Record<string, string | null>; banners: Banner[] }

type ApiCollection<T> = {
  data: T[]
}

type PaginatedProducts = ApiCollection<Product> & {
  current_page: number
  last_page: number
  total: number
}

const categoryStyle: Record<string, { symbol: string; tone: string; subtitle: string }> = {
  'demo-girls': { symbol: '🎀', tone: 'rose', subtitle: 'ستايلات لكل يوم' },
  'demo-boys': { symbol: '🧢', tone: 'blue', subtitle: 'راحة وشياكة' },
  'demo-baby': { symbol: '🧸', tone: 'sand', subtitle: 'نعومة من أول يوم' },
  'demo-accessories': { symbol: '🎒', tone: 'lavender', subtitle: 'تفاصيل تكمل اللوك' },
}

const formatPrice = (piastres: number) =>
  new Intl.NumberFormat('ar-EG', {
    style: 'currency',
    currency: 'EGP',
    maximumFractionDigits: 2,
  }).format(piastres / 100)

export function HomePage() {
  const storefrontQuery = useQuery({ queryKey: ['storefront'], queryFn: () => apiRequest<{ data: StorefrontData }>('storefront'), staleTime: 60_000 })
  const banners = storefrontQuery.data?.data.banners ?? []
  const categoriesQuery = useQuery({
    queryKey: ['catalog', 'categories'],
    queryFn: () => apiRequest<ApiCollection<Category>>('categories'),
    staleTime: 60_000,
  })

  const productsQuery = useQuery({
    queryKey: ['catalog', 'featured-products'],
    queryFn: () => apiRequest<PaginatedProducts>('products?featured=true&per_page=8'),
    staleTime: 60_000,
  })

  const categories = categoriesQuery.data?.data ?? []
  const products = productsQuery.data?.data ?? []

  return (
    <>
      {banners.length > 0 ? (
        <section className="home-banner" aria-label="عروض المتجر">
          {banners.slice(0, 3).map((banner, index) => (
            <article className="home-banner-slide" key={banner.id}>
              <img src={banner.image_url} alt={banner.image_alt ?? banner.title} loading={index === 0 ? "eager" : "lazy"} fetchPriority={index === 0 ? "high" : "auto"} />
              <div className="home-banner-copy"><span className="eyebrow">مطرحك</span><h1>{banner.title}</h1>{banner.subtitle && <p>{banner.subtitle}</p>}{banner.cta_label && banner.cta_url && <a className="primary-button" href={banner.cta_url}>{banner.cta_label}<ArrowLeft size={18}/></a>}</div>
            </article>
          ))}
        </section>
      ) : (
        <section className="hero">
          <div className="hero-copy">
            <span className="eyebrow"><Sparkles size={15} /> اختيارات معمولة بحب</span>
            <h1>كل يوم حكاية<br /><em>ستايل جديد</em> لصغيرك</h1>
            <p>اكتشفي قطع مريحة وشكلها يفرّح، واختاري اللي يناسب مغامراتهم كل يوم.</p>
            <a className="primary-button" href="#categories">اكتشفي مجموعتنا <ArrowLeft size={18} /></a>
            <div className="hero-note"><span>✳</span> اختيارات حلوة، وراحة طول اليوم</div>
          </div>
          <div className="hero-art" aria-label="رسمة توضيحية لملابس أطفال">
            <div className="art-orbit orbit-one" />
            <div className="art-orbit orbit-two" />
            <div className="art-sun">✳</div>
            <div className="art-card card-back"><span>NEW</span><div className="shirt shirt-blue" /></div>
            <div className="art-card card-front"><span>Little joys</span><div className="shirt shirt-peach" /></div>
            <div className="art-sticker">made<br />with love ♡</div>
          </div>
        </section>
      )}

      <section className="section categories-section" id="categories">
        <div className="section-heading">
          <div><span className="eyebrow">اختاري اللي بتحبيه</span><h2>تسوقي حسب القسم</h2></div>
          <Link to="/shop">كل المنتجات <ArrowLeft size={16} /></Link>
        </div>

        {categoriesQuery.isPending && <p className="catalog-message">بنحمّل الأقسام...</p>}
        {categoriesQuery.isError && <p className="catalog-message">مش قادرين نحمّل الأقسام دلوقتي. اتأكدي إن الـ API شغال.</p>}
        {categories.length > 0 && (
          <div className="category-grid">
            {categories.map((category) => {
              const style = categoryStyle[category.slug] ?? { symbol: '🧺', tone: 'sand', subtitle: 'اكتشفي المجموعة' }
              return (
                <Link className={`category-card ${style.tone}`} to={`/shop?category=${category.slug}`} key={category.id}>
                  <span className="category-symbol">{style.symbol}</span>
                  <span className="category-info"><strong>{category.name}</strong><small>{category.products_count} منتج · {style.subtitle}</small></span>
                  <span className="category-arrow"><ArrowLeft size={17} /></span>
                </Link>
              )
            })}
          </div>
        )}
      </section>

      <section className="section products-section" id="new-arrivals">
        <div className="section-heading">
          <div><span className="eyebrow">اختيارات مطرحك</span><h2>منتجات مميزة</h2></div>
          <span className="section-note">تشكيلة تجريبية للعرض</span>
        </div>

        {productsQuery.isPending && <p className="catalog-message">بنجهزلك المنتجات...</p>}
        {productsQuery.isError && <p className="catalog-message">المنتجات مش متاحة دلوقتي. حاولي تاني بعد تشغيل الـ API.</p>}
        {!productsQuery.isPending && !productsQuery.isError && products.length === 0 && (
          <p className="catalog-message">لسه مفيش منتجات منشورة. هنضيفها أول ما الكتالوج يبقى جاهز.</p>
        )}

        {products.length > 0 && (
          <div className="product-grid">
            {products.map((product) => (
              <Link className="product-card" to={`/products/${product.slug}`} key={product.id}>
                <div className="product-image-wrap">
                  {product.image_url ? (
                    <img src={product.image_url} alt={product.name} loading="lazy" />
                  ) : (
                    <div className="product-image-placeholder">مطرحك</div>
                  )}
                  {product.is_demo && <span className="demo-label">صورة وبيانات تجريبية</span>}
                </div>
                <div className="product-card-info">
                  {product.category && <small>{product.category.name}</small>}
                  <h3>{product.name}</h3>
                  {product.short_description && <p>{product.short_description}</p>}
                  <strong>{product.price_from_piastres !== null ? formatPrice(product.price_from_piastres) : 'السعر قريبًا'}</strong>
                </div>
              </Link>
            ))}
          </div>
        )}
      </section>

      <section className="section welcome-strip">
        <span className="welcome-icon">♡</span>
        <div><span className="eyebrow">مطرحك</span><h2>كل حاجة حلوة لصغيرك</h2><p>بنجهزلك تجربة تسوق أسهل ومجموعات تختاري منها براحتك.</p></div>
      </section>
    </>
  )
}
