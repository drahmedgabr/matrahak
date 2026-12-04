import { createBrowserRouter } from 'react-router-dom'
import { StoreLayout } from './app/StoreLayout'
import { HomePage } from './features/home/HomePage'
import { NotFoundPage } from './features/misc/NotFoundPage'
import { ShopPage } from './features/products/ShopPage'
import { ProductPage } from './features/products/ProductPage'
import { CartPage } from './features/cart/CartPage'
import { CheckoutPage } from './features/cart/CheckoutPage'

export const router = createBrowserRouter([
  {
    element: <StoreLayout />,
    errorElement: <NotFoundPage />,
    children: [
      { path: '/', element: <HomePage /> },
      { path: '/shop', element: <ShopPage /> },
      { path: '/products/:slug', element: <ProductPage /> },\n      { path: '/cart', element: <CartPage /> },\n      { path: '/checkout', element: <CheckoutPage /> },
      { path: '*', element: <NotFoundPage /> },
    ],
  },
])
