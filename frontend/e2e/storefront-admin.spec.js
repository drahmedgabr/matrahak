import { test, expect } from '@playwright/test'

const product = {
  id: 41,
  name: 'طقم أطفال قطني',
  slug: 'cotton-kids-set',
  short_description: 'طقم قطني مريح للاستخدام اليومي',
  description: 'خامة قطنية ناعمة.',
  is_demo: false,
  is_featured: true,
  category: { name: 'ملابس أطفال', slug: 'kids-clothes' },
  brand: null,
  image_url: null,
  price_from_piastres: 12500,
  price_to_piastres: 12500,
  images: [],
  variants: [{ id: 410, price_piastres: 12500, sale_price_piastres: null, in_stock: true, attributes: [] }],
}

const orderNumber = 'MH-E2E123456'

async function installStorefrontApiMocks(page) {
  let submittedOrder = false
  let submittedPayload

  await page.route('**/api/v1/**', async (route) => {
    const request = route.request()
    const path = new URL(request.url()).pathname.replace('/api/v1', '')

    if (path === '/storefront' && request.method() === 'GET') {
      return route.fulfill({ json: { data: { settings: { store_name: 'مطرحك' }, banners: [] } } })
    }
    if (path === '/categories' && request.method() === 'GET') {
      return route.fulfill({ json: { data: [{ id: 1, name: 'ملابس أطفال', slug: 'kids-clothes', products_count: 1 }] } })
    }
    if (path === '/products' && request.method() === 'GET') {
      return route.fulfill({ json: { data: [{ ...product }], current_page: 1, last_page: 1, total: 1 } })
    }
    if (path === '/products/' + product.slug && request.method() === 'GET') {
      return route.fulfill({ json: { data: product } })
    }
    if (path === '/coupons/validate' && request.method() === 'POST') {
      expect(request.postDataJSON().code).toBe('SAVE10')
      return route.fulfill({ json: { data: { code: 'SAVE10', discount_piastres: 1250, subtotal_piastres: 12500, message: 'تم تطبيق الخصم.' } } })
    }
    if (path === '/shipping-zones' && request.method() === 'GET') {
      return route.fulfill({
        json: { data: [{ id: 7, governorate: 'القاهرة', area: 'مدينة نصر', fee_piastres: 2500, free_shipping_threshold_piastres: null, estimated_days: 2 }] },
      })
    }
    if (path === '/orders' && request.method() === 'POST') {
      submittedPayload = request.postDataJSON()
      submittedOrder = true
      expect(request.headers()['idempotency-key']).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i)
      expect(submittedPayload.items).toEqual([{ variant_id: 410, quantity: 1 }])
      expect(submittedPayload.shipping_zone_id).toBe(7)
      expect(submittedPayload.coupon_code).toBe('SAVE10')
      return route.fulfill({
        status: 201,
        json: { data: {
          order_number: orderNumber,
          status: 'pending_confirmation',
          subtotal_piastres: 12500,
          shipping_piastres: 2500,
          coupon_code: 'SAVE10',
          discount_piastres: 1250,
          total_piastres: 13750,
          message: 'تم استلام طلبك، وفريقنا هيتواصل معاكي لتأكيد التوفر ومصاريف التوصيل.',
        } },
      })
    }
    if (path === '/orders/track' && request.method() === 'POST') {
      const body = request.postDataJSON()
      if (!submittedOrder || body.phone !== '01012345678' || body.order_number !== orderNumber) {
        return route.fulfill({ status: 404, json: { message: 'بيانات الطلب غير صحيحة.' } })
      }
      return route.fulfill({
        json: { data: {
          order_number: orderNumber,
          status: 'pending_confirmation',
          created_at: '2026-12-04T09:00:00Z',
          shipping_governorate: 'القاهرة',
          shipping_area: 'مدينة نصر',
          subtotal_piastres: 12500,
          shipping_piastres: 2500,
          coupon_code: 'SAVE10',
          discount_piastres: 1250,
          total_piastres: 13750,
          items: [{ product_name: product.name, variant_attributes: [], quantity: 1, line_total_piastres: 12500 }],
          status_history: [{ to_status: 'pending_confirmation', created_at: '2026-12-04T09:00:00Z' }],
        } },
      })
    }

    return route.fulfill({ status: 404, json: { message: 'Unexpected mocked API request: ' + path } })
  })

  await page.route('**/account-api/**', async (route) => {
    return route.fulfill({ status: 401, json: { message: 'Unauthenticated.' } })
  })

  return { getSubmittedPayload: () => submittedPayload }
}

test('customer can browse, add to cart, submit a guest order, and track it', async ({ page }) => {
  const api = await installStorefrontApiMocks(page)

  await page.goto('/')
  await expect(page.getByRole('heading', { name: 'تسوقي حسب القسم' })).toBeVisible()
  await expect(page.getByRole('link', { name: /طقم أطفال قطني/ })).toBeVisible()

  await page.getByRole('link', { name: /طقم أطفال قطني/ }).click()
  await expect(page.getByRole('heading', { name: product.name })).toBeVisible()
  await page.getByRole('button', { name: 'إضافة للسلة' }).click()

  await page.getByRole('link', { name: /سلة التسوق/ }).click()
  await expect(page.getByRole('heading', { name: 'سلة التسوق' })).toBeVisible()
  await expect(page.getByText(product.name)).toBeVisible()
  await page.getByRole('link', { name: 'كمّلي بيانات الطلب' }).click()

  await expect(page.getByRole('heading', { name: 'إتمام الطلب' })).toBeVisible()
  await page.getByLabel('الاسم بالكامل').fill('عميل اختبار')
  await page.getByLabel('رقم الموبايل').fill('01012345678')
  await page.getByLabel('العنوان بالتفصيل').fill('شارع الاختبار، مدينة نصر')
  await page.getByLabel('المحافظة').selectOption('القاهرة')
  await page.getByLabel('المنطقة / المركز').selectOption('7')
  await page.getByLabel('كود الخصم').fill('SAVE10')
  await page.getByRole('button', { name: 'تطبيق' }).click()
  await expect(page.getByText('تم تطبيق SAVE10')).toBeVisible()
  await page.getByRole('button', { name: 'تأكيد وإرسال الطلب' }).click()

  await expect(page.getByRole('heading', { name: 'شكرًا لثقتك في مطرحك' })).toBeVisible()
  await expect(page.getByText(orderNumber)).toBeVisible()
  await expect(page.getByText('كود الخصم: SAVE10')).toBeVisible()
  expect(api.getSubmittedPayload().customer.name).toBe('عميل اختبار')

  await page.getByRole('link', { name: 'تابعي حالة طلبك' }).click()
  await expect(page.getByRole('heading', { name: 'طلبك وصل لفين؟' })).toBeVisible()
  await page.getByLabel('رقم الطلب').fill(orderNumber)
  await page.getByLabel('رقم الموبايل').fill('01012345678')
  await page.getByRole('button', { name: 'عرض حالة الطلب' }).click()
  await expect(page.getByRole('heading', { name: orderNumber })).toBeVisible()
  await expect(page.locator('.tracked-order-header .admin-status')).toHaveText('في انتظار التأكيد')

  await page.getByLabel('رقم الموبايل').fill('01000000000')
  await page.getByRole('button', { name: 'عرض حالة الطلب' }).click()
  await expect(page.getByRole('alert')).toHaveText('بيانات الطلب غير صحيحة.')
})

test('admin can sign in, inspect an order, and confirm it', async ({ page }) => {
  let currentStatus = 'pending_confirmation'
  const adminOrder = {
    id: 91,
    order_number: 'MH-ADMIN12345',
    customer_name: 'عميل الإدارة',
    phone: '01012345678',
    city: 'القاهرة',
    total_piastres: 15000,
    status: currentStatus,
    created_at: '2026-12-04T09:00:00Z',
    items_count: 1,
  }

  await page.route('**/admin-api/**', async (route) => {
    const request = route.request()
    const path = new URL(request.url()).pathname.replace('/admin-api/', '')

    if (path === 'csrf' && request.method() === 'GET') {
      return route.fulfill({ json: { csrf_token: 'e2e-csrf-token' } })
    }
    if (path === 'me' && request.method() === 'GET') {
      return route.fulfill({ status: 401, json: { message: 'Unauthenticated.' } })
    }
    if (path === 'login' && request.method() === 'POST') {
      expect(request.headers()['x-csrf-token']).toBe('e2e-csrf-token')
      expect(request.postDataJSON()).toEqual({ email: 'support@matrahak.test', password: 'TestPassword123!' })
      return route.fulfill({
        json: { data: { id: 3, name: 'موظف الدعم', email: 'support@matrahak.test', role: 'customer_support' } },
      })
    }
    if (path === 'dashboard' && request.method() === 'GET') {
      return route.fulfill({
        json: { data: { products_count: 8, orders_count: 3, customers_count: 2, revenue_piastres: 15000, latest_orders: [adminOrder] } },
      })
    }
    if (path.startsWith('orders/') && request.method() === 'GET') {
      return route.fulfill({
        json: { data: {
          ...adminOrder,
          status: currentStatus,
          email: null,
          address: 'شارع الاختبار',
          address_details: null,
          customer_notes: null,
          shipping_piastres: 2500,
          coupon_code: null,
          discount_piastres: 0,
          shipping_governorate: 'القاهرة',
          shipping_area: 'مدينة نصر',
          items: [{
            product_name: 'طقم أطفال قطني',
            variant_sku: 'KIDS-001',
            variant_attributes: [],
            quantity: 1,
            unit_price_piastres: 12500,
            line_total_piastres: 12500,
          }],
          status_history: [{
            from_status: null,
            to_status: currentStatus,
            note: null,
            changed_by: null,
            created_at: '2026-12-04T09:00:00Z',
          }],
        } },
      })
    }
    if (path === 'orders' && request.method() === 'GET') {
      return route.fulfill({ json: { data: [{ ...adminOrder, status: currentStatus }], current_page: 1, last_page: 1, total: 1 } })
    }
    if (path === 'orders/91/status' && request.method() === 'PATCH') {
      expect(request.postDataJSON().status).toBe('confirmed')
      currentStatus = 'confirmed'
      return route.fulfill({ json: { message: 'تم تحديث حالة الطلب.' } })
    }
    if (path === 'logout' && request.method() === 'POST') {
      return route.fulfill({ json: { message: 'تم تسجيل الخروج.' } })
    }

    return route.fulfill({ status: 404, json: { message: 'Unexpected admin request: ' + path } })
  })

  await page.goto('/admin')
  await expect(page.getByRole('heading', { name: 'تسجيل دخول الإدارة' })).toBeVisible()
  await page.getByLabel('البريد الإلكتروني').fill('support@matrahak.test')
  await page.getByLabel('كلمة المرور').fill('TestPassword123!')
  await page.getByRole('button', { name: 'دخول آمن' }).click()

  await expect(page.getByRole('heading', { name: 'لوحة الإدارة' })).toBeVisible()
  await expect(page.getByText('موظف الدعم')).toBeVisible()
  await expect(page.getByRole('button', { name: 'MH-ADMIN12345' })).toBeVisible()
  await page.getByRole('button', { name: 'MH-ADMIN12345' }).click()

  await expect(page.getByRole('heading', { name: 'تفاصيل MH-ADMIN12345' })).toBeVisible()
  await page.getByLabel('تحديث الحالة').selectOption('confirmed')
  await page.getByRole('button', { name: 'حفظ الحالة' }).click()
  await expect(page.locator('.admin-table tbody tr .admin-status')).toHaveText('تم التأكيد')
})


test('customer can register, recover from a validation error, and manage the wishlist', async ({ page }) => {
  let registered = false
  let saved = false
  let registrationAttempts = 0
  const customer = { id: 55, name: 'عميلة الاختبار', email: 'customer@matrahak.test' }
  const wishlistProduct = {
    id: product.id,
    name: product.name,
    slug: product.slug,
    short_description: product.short_description,
    image_url: null,
    price_from_piastres: 12500,
    category: product.category,
    brand: null,
  }

  await page.route('**/api/v1/**', async (route) => {
    const request = route.request()
    const path = new URL(request.url()).pathname.replace('/api/v1', '')
    if (path === '/storefront' && request.method() === 'GET') {
      return route.fulfill({ json: { data: { settings: { store_name: 'مطرحك' }, banners: [] } } })
    }
    if (path === '/products/' + product.slug && request.method() === 'GET') {
      return route.fulfill({ json: { data: product } })
    }
    return route.fulfill({ status: 404, json: { message: 'Unexpected storefront request: ' + path } })
  })

  await page.route('**/account-api/**', async (route) => {
    const request = route.request()
    const path = new URL(request.url()).pathname.replace('/account-api/', '')

    if (path === 'csrf' && request.method() === 'GET') {
      return route.fulfill({ json: { csrf_token: 'customer-e2e-csrf' } })
    }
    if (path === 'me' && request.method() === 'GET') {
      return registered
        ? route.fulfill({ json: { data: customer } })
        : route.fulfill({ status: 401, json: { message: 'Unauthenticated.' } })
    }
    if (path === 'register' && request.method() === 'POST') {
      registrationAttempts++
      expect(request.headers()['x-csrf-token']).toBe('customer-e2e-csrf')
      const body = request.postDataJSON()
      expect(body.email).toBe(customer.email)
      if (body.password !== body.password_confirmation) {
        return route.fulfill({
          status: 422,
          json: { message: 'بيانات التسجيل غير صحيحة.', errors: { password_confirmation: ['كلمة المرور غير متطابقة.'] } },
        })
      }
      registered = true
      return route.fulfill({ status: 201, json: { data: customer } })
    }
    if (path === 'orders' && request.method() === 'GET') {
      return route.fulfill({ json: { data: [], current_page: 1, last_page: 1, total: 0 } })
    }
    if (path === 'wishlist' && request.method() === 'GET') {
      return route.fulfill({ json: { data: saved ? [wishlistProduct] : [] } })
    }
    if (path === 'wishlist/' + product.slug && request.method() === 'POST') {
      expect(request.headers()['x-csrf-token']).toBe('customer-e2e-csrf')
      saved = true
      return route.fulfill({ status: 201, json: { message: 'تمت الإضافة للمفضلة.' } })
    }
    if (path === 'wishlist/' + product.slug && request.method() === 'DELETE') {
      expect(request.headers()['x-csrf-token']).toBe('customer-e2e-csrf')
      saved = false
      return route.fulfill({ json: { message: 'تمت الإزالة من المفضلة.' } })
    }

    return route.fulfill({ status: 404, json: { message: 'Unexpected account request: ' + path } })
  })

  await page.goto('/account')
  await expect(page.getByRole('heading', { name: 'تسجيل الدخول' })).toBeVisible()
  await page.getByRole('button', { name: /لسه معندكيش حساب/ }).click()
  await expect(page.getByRole('heading', { name: 'إنشاء حساب جديد' })).toBeVisible()
  await page.getByLabel('الاسم بالكامل').fill(customer.name)
  await page.getByLabel('البريد الإلكتروني').fill(customer.email)
  await page.getByLabel('كلمة المرور', { exact: true }).fill('StrongPassword123!')
  await page.getByLabel('تأكيد كلمة المرور', { exact: true }).fill('DifferentPassword123!')
  await page.getByRole('button', { name: 'إنشاء الحساب' }).click()
  await expect(page.getByRole('alert')).toHaveText('كلمة المرور غير متطابقة.')

  await page.getByLabel('تأكيد كلمة المرور', { exact: true }).fill('StrongPassword123!')
  await page.getByRole('button', { name: 'إنشاء الحساب' }).click()
  await expect(page.getByRole('heading', { name: 'أهلًا يا عميلة الاختبار' })).toBeVisible()
  await expect(page.getByText('لسه معندكيش طلبات مرتبطة بالحساب')).toBeVisible()
  expect(registrationAttempts).toBe(2)

  await page.goto('/products/' + product.slug)
  await expect(page.getByRole('heading', { name: product.name })).toBeVisible()
  await page.getByRole('button', { name: 'إضافة للمفضلة' }).click()
  await expect(page.getByRole('button', { name: 'إزالة من المفضلة' })).toHaveAttribute('aria-pressed', 'true')

  await page.goto('/wishlist')
  await expect(page.getByRole('heading', { name: 'قائمة المفضلة' })).toBeVisible()
  await expect(page.getByRole('heading', { name: product.name })).toBeVisible()
  await page.getByRole('button', { name: 'إزالة من المفضلة' }).click()
  await expect(page.getByRole('heading', { name: 'لسه مفيش منتجات في المفضلة' })).toBeVisible()
})
