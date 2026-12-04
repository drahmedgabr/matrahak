import { useEffect, useState, type FormEvent } from 'react'
import { Plus, RefreshCw, Trash2, Package } from 'lucide-react'

type AdminRequest = <T>(path: string, init?: RequestInit) => Promise<T>
type Category = { id: number; name: string; slug: string; image_path: string | null; is_active: boolean; products_count: number }
type Brand = { id: number; name: string; slug: string; is_active: boolean }
type AttributeValue = { id: number; value: string; value_code: string | null }
type Attribute = { id: number; name: string; values: AttributeValue[] }
type VariantDraft = { sku: string; price: string; stock: string; attributeIds: number[] }
type ProductVariant = { id: number; sku: string; price_piastres: number; sale_price_piastres: number | null; stock_quantity: number; is_active: boolean; attributes: { attribute: string | null; value: string }[] }
type ProductImage = { id: number; url: string; alt_text: string | null; is_primary: boolean }
type Product = { id: number; name: string; slug: string; status: string; is_featured: boolean; is_demo: boolean; category: { id: number; name: string } | null; brand: { id: number; name: string } | null; image_url: string | null; images: ProductImage[]; variants: ProductVariant[] }
type Page<T> = { data: T[] }

const money = (value: number) => new Intl.NumberFormat('ar-EG', { style: 'currency', currency: 'EGP' }).format(value / 100)

const emptyVariant = (): VariantDraft => ({ sku: '', price: '', stock: '0', attributeIds: [] })

export function CatalogManager({ request }: { request: AdminRequest }) {
  const [categories, setCategories] = useState<Category[]>([])
  const [brands, setBrands] = useState<Brand[]>([])
  const [attributes, setAttributes] = useState<Attribute[]>([])
  const [products, setProducts] = useState<Product[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [saving, setSaving] = useState(false)
  const [variants, setVariants] = useState<VariantDraft[]>([emptyVariant()])

  async function refresh() {
    setLoading(true)
    setError('')
    try {
      const [categoryResult, brandResult, attributeResult, productResult] = await Promise.all([
        request<Page<Category>>('categories'),
        request<Page<Brand>>('brands'),
        request<Page<Attribute>>('attributes'),
        request<Page<Product>>('products?per_page=50'),
      ])
      setCategories(categoryResult.data)
      setBrands(brandResult.data)
      setAttributes(attributeResult.data)
      setProducts(productResult.data)
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'تعذر تحميل الكتالوج.')
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => { void refresh() }, [request])

  async function createCategory(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const formElement = event.currentTarget
    const form = new FormData(formElement)
    setSaving(true)
    setError('')
    try {
      await request('categories', {
        method: 'POST',
        body: JSON.stringify({
          name: String(form.get('name')).trim(),
          slug: String(form.get('slug')).trim(),
          image_path: String(form.get('image_path') ?? '').trim() || null,
        }),
      })
      formElement.reset()
      await refresh()
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'تعذر إضافة القسم.')
    } finally {
      setSaving(false)
    }
  }

  async function createProduct(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const formElement = event.currentTarget
    const form = new FormData(formElement)
    const priceInPiastres = (value: string) => Math.round(Number(value) * 100)
    setSaving(true)
    setError('')
    try {
      await request('products', {
        method: 'POST',
        body: JSON.stringify({
          category_id: Number(form.get('category_id')),
          brand_id: String(form.get('brand_id') ?? '') ? Number(form.get('brand_id')) : null,
          name: String(form.get('name')).trim(),
          slug: String(form.get('slug')).trim(),
          short_description: String(form.get('short_description') ?? '').trim() || null,
          description: String(form.get('description') ?? '').trim() || null,
          status: String(form.get('status')),
          is_featured: form.get('is_featured') === 'on',
          image_url: String(form.get('image_url') ?? '').trim() || null,
          variants: variants.map((variant) => ({
            sku: variant.sku.trim(),
            price_piastres: priceInPiastres(variant.price),
            stock_quantity: Number(variant.stock),
            attribute_value_ids: variant.attributeIds,
          })),
        }),
      })
      formElement.reset()
      setVariants([emptyVariant()])
      await refresh()
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'تعذر حفظ المنتج.')
    } finally {
      setSaving(false)
    }
  }

  async function deleteCategory(id: number) {
    if (!window.confirm('متأكدة إنك عايزة تحذفي القسم؟')) return
    try {
      await request(`categories/${id}`, { method: 'DELETE' })
      await refresh()
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'تعذر حذف القسم.')
    }
  }

  async function uploadImages(productId: number, files: File[], makePrimary = false) {
    setSaving(true)
    setError('')
    let uploadError = ''
    try {
      for (const [index, file] of files.entries()) {
        const form = new FormData()
        form.append('image', file)
        if (makePrimary && index === 0) form.append('is_primary', '1')
        await request(`products/${productId}/images`, { method: 'POST', body: form })
      }
    } catch (reason) {
      uploadError = reason instanceof Error ? reason.message : 'تعذر رفع الصور.'
    } finally {
      setSaving(false)
      await refresh()
      if (uploadError) setError(uploadError)
    }
  }

  async function deleteProductImage(productId: number, image: ProductImage) {
    if (!window.confirm('متأكدة إنك عايزة تحذفي الصورة دي؟')) return
    setSaving(true)
    try {
      await request(`products/${productId}/images/${image.id}`, { method: 'DELETE' })
      await refresh()
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'تعذر حذف الصورة.')
    } finally {
      setSaving(false)
    }
  }
  async function deleteProduct(id: number) {
    if (!window.confirm('هيتم إخفاء المنتج من المتجر. متأكدة؟')) return
    try {
      await request(`products/${id}`, { method: 'DELETE' })
      await refresh()
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'تعذر إخفاء المنتج.')
    }
  }

  async function toggleProduct(product: Product) {
    try {
      await request(`products/${product.id}`, {
        method: 'PATCH',
        body: JSON.stringify({ status: product.status === 'published' ? 'draft' : 'published' }),
      })
      await refresh()
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'تعذر تغيير حالة المنتج.')
    }
  }

  async function adjustStock(variant: ProductVariant, delta: number) {
    try {
      await request(`variants/${variant.id}`, {
        method: 'PATCH',
        body: JSON.stringify({ stock_delta: delta }),
      })
      await refresh()
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'تعذر تعديل المخزون.')
    }
  }

  function updateVariant(index: number, changes: Partial<VariantDraft>) {
    setVariants((current) => current.map((variant, i) => i === index ? { ...variant, ...changes } : variant))
  }

  return (
    <section className="admin-panel catalog-manager">
      <div className="admin-section-heading">
        <div><h2>إدارة الكتالوج</h2><p>إضافة الأقسام والمنتجات وإدارة أسعار المتغيرات والمخزون.</p></div>
        <button className="admin-refresh" onClick={() => void refresh()}><RefreshCw size={15}/> تحديث</button>
      </div>
      {error && <div className="admin-error" role="alert">{error}</div>}
      {loading ? <p className="admin-empty">بنحمّل الكتالوج...</p> : (
        <>
          <div className="catalog-admin-grid">
            <form className="catalog-form" onSubmit={createCategory}>
              <h3>إضافة قسم</h3>
              <label>اسم القسم<input name="name" required maxLength={150} /></label>
              <label>الرابط المختصر (slug)<input name="slug" required pattern="[A-Za-z0-9_-]+" maxLength={180} /></label>
              <label>رابط صورة القسم (اختياري)<input name="image_path" type="url" /></label>
              <button className="primary-button" disabled={saving}><Plus size={15}/> إضافة القسم</button>
            </form>

            <form className="catalog-form" onSubmit={createProduct}>
              <h3>إضافة منتج</h3>
              <label>اسم المنتج<input name="name" required maxLength={200} /></label>
              <label>الرابط المختصر (slug)<input name="slug" required pattern="[A-Za-z0-9_-]+" maxLength={220} /></label>
              <label>القسم<select name="category_id" required defaultValue=""><option value="" disabled>اختاري القسم</option>{categories.filter((category) => category.is_active).map((category) => <option key={category.id} value={category.id}>{category.name}</option>)}</select></label>
              <label>البراند (اختياري)<select name="brand_id" defaultValue=""><option value="">بدون براند</option>{brands.filter((brand) => brand.is_active).map((brand) => <option key={brand.id} value={brand.id}>{brand.name}</option>)}</select></label>
              <label>وصف مختصر<input name="short_description" maxLength={500}/></label>
              <label>الوصف الكامل<textarea name="description" rows={2}/></label>
              <label>رابط الصورة الرئيسية<input name="image_url" type="url" placeholder="https://..." /></label>
              <label>حالة المنتج<select name="status" defaultValue="draft"><option value="draft">مسودة</option><option value="published">منشور</option></select></label>
              <label className="catalog-checkbox"><input name="is_featured" type="checkbox"/> منتج مميز</label>
              <div className="catalog-variants-heading"><strong>المتغيرات والمخزون</strong><button type="button" onClick={() => setVariants((current) => [...current, emptyVariant()])}><Plus size={13}/> متغير جديد</button></div>
              {variants.map((variant, index) => (
                <div className="catalog-variant-draft" key={index}>
                  <div className="catalog-variant-title"><strong>متغير {index + 1}</strong>{variants.length > 1 && <button type="button" onClick={() => setVariants((current) => current.filter((_, i) => i !== index))}><Trash2 size={13}/></button>}</div>
                  <label>SKU<input required value={variant.sku} onChange={(event) => updateVariant(index, { sku: event.target.value })}/></label>
                  <div className="catalog-inline-fields">
                    <label>السعر بالجنيه<input required type="number" min="0.01" step="0.01" value={variant.price} onChange={(event) => updateVariant(index, { price: event.target.value })}/></label>
                    <label>الكمية<input required type="number" min="0" max="1000000" step="1" value={variant.stock} onChange={(event) => updateVariant(index, { stock: event.target.value })}/></label>
                  </div>
                  {attributes.length > 0 && <label>المقاس / اللون / الخصائص<select multiple value={variant.attributeIds.map(String)} onChange={(event) => updateVariant(index, { attributeIds: Array.from(event.target.selectedOptions).map((option) => Number(option.value)) })}>{attributes.flatMap((attribute) => attribute.values.map((value) => <option key={value.id} value={value.id}>{attribute.name}: {value.value}</option>))}</select><small>اختاري قيمة واحدة فقط من كل نوع خاصية.</small></label>}
                </div>
              ))}
              <button className="primary-button" disabled={saving || categories.length === 0 || variants.some((variant) => !variant.sku.trim() || Number(variant.price) <= 0 || !Number.isFinite(Number(variant.price)))}><Plus size={15}/> حفظ المنتج</button>
            </form>
          </div>

          <div className="catalog-lists">
            <div>
              <h3>الأقسام ({categories.length})</h3>
              {categories.map((category) => <div className="catalog-list-row" key={category.id}><span><strong>{category.name}</strong><small>{category.slug} · {category.products_count} منتج</small></span><button aria-label="حذف القسم" onClick={() => void deleteCategory(category.id)}><Trash2 size={14}/></button></div>)}
            </div>
            <div>
              <h3>المنتجات ({products.length})</h3>
              {products.map((product) => <article className="catalog-product-row" key={product.id}>
                <div className="catalog-product-main">{product.image_url ? <img src={product.image_url} alt="" /> : <span className="catalog-product-placeholder"><Package size={20}/></span>}<div><strong>{product.name}</strong><small>{product.category?.name ?? 'بدون قسم'}{product.brand ? ' · ' + product.brand.name : ''} · {product.slug}{product.is_demo ? ' · تجريبي' : ''}</small></div></div>
                <div className="catalog-product-actions"><span className={product.status === 'published' ? 'admin-status status-delivered' : 'admin-status'}>{product.status === 'published' ? 'منشور' : 'مسودة'}</span><button onClick={() => void toggleProduct(product)}>{product.status === 'published' ? 'إخفاء' : 'نشر'}</button><label className="catalog-upload-button">رفع صور<input type="file" accept="image/jpeg,image/png,image/webp" multiple disabled={saving} onChange={(event) => { const files = event.currentTarget.files; if (files?.length) void uploadImages(product.id, Array.from(files)); event.currentTarget.value = '' }}/></label><label className="catalog-upload-button">استبدال الرئيسية<input type="file" accept="image/jpeg,image/png,image/webp" disabled={saving} onChange={(event) => { const file = event.currentTarget.files?.[0]; if (file) void uploadImages(product.id, [file], true); event.currentTarget.value = '' }}/></label><button className="catalog-delete" onClick={() => void deleteProduct(product.id)}><Trash2 size={13}/></button></div>
                {product.images.length > 0 && <div className="catalog-image-list">{product.images.map((image) => <div className="catalog-image-item" key={image.id}><img src={image.url} alt={image.alt_text ?? ''}/><span>{image.is_primary ? 'الصورة الرئيسية' : 'صورة إضافية'}</span><button disabled={saving} onClick={() => void deleteProductImage(product.id, image)}>حذف</button></div>)}</div>}
                <div className="catalog-variant-list">{product.variants.map((variant) => <div key={variant.id}><span><b>{variant.sku}</b> · {money(variant.sale_price_piastres ?? variant.price_piastres)} · المخزون: {variant.stock_quantity}<small>{variant.attributes.map((attribute) => attribute.value).join(' / ')}</small></span><span className="catalog-stock-actions"><button disabled={variant.stock_quantity <= 0} onClick={() => void adjustStock(variant, -1)}>−</button><button onClick={() => void adjustStock(variant, 1)}>+</button></span></div>)}</div>
              </article>)}
            </div>
          </div>
        </>
      )}
    </section>
  )
}
