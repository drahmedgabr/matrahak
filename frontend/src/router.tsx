import { createBrowserRouter } from 'react-router-dom'
import { StoreLayout } from './app/StoreLayout'
import { HomePage } from './features/home/HomePage'
import { NotFoundPage } from './features/misc/NotFoundPage'
import { ShopPage } from './features/products/ShopPage'
import { ProductPage } from './features/products/ProductPage'
import { CartPage } from './features/cart/CartPage'
import { CheckoutPage } from './features/cart/CheckoutPage'
import { AdminPage } from './features/admin/AdminPage'
import { TrackOrderPage } from './features/orders/TrackOrderPage'
import { AccountPage } from './features/account/AccountPage'
import { WishlistPage } from './features/wishlist/WishlistPage'

export const router = createBrowserRouter([
  { path: '/admin', element: <AdminPage /> },
  {
    element: <StoreLayout />,
    errorElement: <NotFoundPage />,
    children: [
      { path: '/', element: <HomePage /> },
      { path: '/shop', element: <ShopPage /> },
      { path: '/products/:slug', element: <ProductPage /> },
      { path: '/cart', element: <CartPage /> },
      { path: '/checkout', element: <CheckoutPage /> },
      { path: '/track-order', element: <TrackOrderPage /> },
      { path: '/account', element: <AccountPage /> },
      { path: '/wishlist', element: <WishlistPage /> },
      { path: '*', element: <NotFoundPage /> },
    ],
  },
])
