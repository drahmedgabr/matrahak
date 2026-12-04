import { useEffect, useMemo, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link, useParams } from 'react-router-dom'
import { ArrowRight, Check, ImageOff } from 'lucide-react'
import { apiRequest } from '../../lib/api'
import { useCart } from '../cart/CartContext'
import { WishlistButton } from '../wishlist/WishlistButton'

type Attribute = { attribute: string | null; value: string; value_code: string | null }
type Variant = {
  id: number
  price_piastres: number
  sale_price_piastres: number | null
  in_stock: boolean
  attributes: Attribute[]
}
type Product = {
  id: number
  name: string
  slug: string
  short_description: string | null
  description: string | null
  is_demo: boolean
  category: { name: string; slug: string } | null
  image_url: string | null
  images: { url: string; alt: string | null; is_primary: boolean }[]
  variants: Variant[]
}
type ApiResource<T> = { data: T }

const formatPrice = (value: number) =>
  new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP' }).format(value / 100)

export function ProductPage() {
  const { slug = '' } = useParams()
  const [selectedImage, setSelectedImage] = useState(0)
  const [selectedAttributes, setSelectedAttributes] = useState<Record<string, string>>({})
  const { addItem } = useCart()

  useEffect(() => {
    setSelectedImage(0)
    setSelectedAttributes({})
  }, [slug])

  const productQuery = useQuery({
    queryKey: ['catalog', 'product', slug],
    queryFn: () => apiRequest<ApiResource<Product>>(`products/${encodeURIComponent(slug)}`),
    enabled: Boolean(slug),
  })

  const product = productQuery.data?.data
  const attributeOptions = useMemo(() => {
    const options = new Map<string, Map<string, string | null>>()
    product?.variants.forEach((variant) => variant.attributes.forEach((attribute) => {
      if (!attribute.attribute) return
      if (!options.has(attribute.attribute)) options.set(attribute.attribute, new Map())
      options.get(attribute.attribute)?.set(attribute.value, attribute.value_code)
    }))
    return options
  }, [product])

  const selectedVariant = product?.variants.find((variant) =>
    variant.attributes.every((attribute) =>
      !attribute.attribute || !selectedAttributes[attribute.attribute] ||
      selectedAttributes[attribute.attribute] === attribute.value,
    ) &&
    Array.from(attributeOptions.keys()).every((name) => selectedAttributes[name]),
  ) ?? (product?.variants.length === 1 ? product.variants[0] : undefined)

  const images = product?.images.length ? product.images : product?.image_url
    ? [{ url: product.image_url, alt: product.name, is_primary: true }]
    : []

  if (productQuery.isPending) return <div className="page-state">بنحمّل تفاصيل المنتج...</div>
  if (productQuery.isError || !product) {
    return (
      <div className="page-state">
        <h1>مش لاقيين المنتج ده</h1>
        <p>ممكن يكون الرابط اتغير أو المنتج مش متاح حاليًا.</p>
        <Link className="primary-button" to="/shop">ارجعي للتسوق</Link>
      </div>
    )
  }

  const activeVariant = selectedVariant
  const activePrice = activeVariant
    ? (activeVariant.sale_price_piastres ?? activeVariant.price_piastres)
    : product.variants.length
      ? Math.min(...product.variants.map((variant) => variant.sale_price_piastres ?? variant.price_piastres))
      : null

  return (
    <div className="product-page">
      <nav className="breadcrumbs" aria-label="مسار الصفحة">
        <Link to="/">الرئيسية</Link><span>/</span>
        <Link to="/shop">تسوقي</Link><span>/</span>
        <span>{product.name}</span>
      </nav>

      {product.is_demo && <div className="demo-notice">بيانات وصور تجريبية — السعر والمخزون غير حقيقيين</div>}

      <div className="product-detail-grid">
        <section className="product-gallery" aria-label="صور المنتج">
          <div className="product-main-image">
            {images[selectedImage]?.url
              ? <img src={images[selectedImage].url} alt={images[selectedImage].alt ?? product.name} />
              : <div className="product-image-placeholder"><ImageOff size={38} /></div>}
          </div>
          {images.length > 1 && (
            <div className="product-thumbnails">
              {images.map((image, index) => (
                <button className={selectedImage === index ? 'thumbnail active' : 'thumbnail'} key={image.url} onClick={() => setSelectedImage(index)} aria-label={`الصورة ${index + 1}`}>
                  <img src={image.url} alt="" />
                </button>
              ))}
            </div>
          )}
        </section>

        <section className="product-information">
          {product.category && <span className="eyebrow">{product.category.name}</span>}
          <h1>{product.name}</h1>
          {product.short_description && <p className="product-lead">{product.short_description}</p>}
          <div className="detail-price">{activePrice !== null ? formatPrice(activePrice) : 'السعر قريبًا'}</div>
          {!product.is_demo && <WishlistButton slug={product.slug} />}

          {Array.from(attributeOptions.entries()).map(([name, values]) => (
            <fieldset className="variant-fieldset" key={name}>
              <legend>{name}</legend>
              <div className="variant-options">
                {Array.from(values.entries()).map(([value, code]) => (
                  <button
                    type="button"
                    key={value}
                    className={selectedAttributes[name] === value ? 'variant-option selected' : 'variant-option'}
                    onClick={() => setSelectedAttributes((current) => ({ ...current, [name]: value }))}
                    aria-pressed={selectedAttributes[name] === value}
                  >
                    {code && <span className="color-dot" style={{ backgroundColor: code }} />}
                    {value}
                    {selectedAttributes[name] === value && <Check size={14} />}
                  </button>
                ))}
              </div>
            </fieldset>
          ))}

          {product.variants.length > 0 && (
            <p className={activeVariant?.in_stock ? 'stock-note available' : 'stock-note'}>
              {activeVariant ? (activeVariant.in_stock ? 'متاح' : 'غير متاح حاليًا') : 'اختاري المقاس واللون لعرض التوفر'}
            </p>
          )}

          {product.description && <div className="product-description"><h2>تفاصيل المنتج</h2><p>{product.description}</p></div>}
          <button
            className="primary-button add-to-cart-button"
            type="button"
            disabled={!activeVariant || !activeVariant.in_stock}
            onClick={() => activeVariant && addItem({
              variantId: activeVariant.id,
              productSlug: product.slug,
              productName: product.name,
              imageUrl: images[0]?.url ?? null,
              attributes: activeVariant.attributes,
              unitPricePiastres: activeVariant.sale_price_piastres ?? activeVariant.price_piastres,
              inStock: activeVariant.in_stock,
              isDemo: product.is_demo,
            })}
          >إضافة للسلة</button>
          {product.is_demo && <p className="coming-soon-note">ده منتج تجريبي للعرض فقط، مش متاح لطلب حقيقي.</p>}
          <Link className="text-link" to="/shop"><ArrowRight size={16} /> رجوع للتسوق</Link>
        </section>
      </div>
    </div>
  )
}
