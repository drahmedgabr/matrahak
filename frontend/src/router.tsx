import { createBrowserRouter } from 'react-router-dom'
import { StoreLayout } from './app/StoreLayout'
import { HomePage } from './features/home/HomePage'
import { NotFoundPage } from './features/misc/NotFoundPage'

export const router = createBrowserRouter([
  {
    element: <StoreLayout />,
    errorElement: <NotFoundPage />,
    children: [
      { path: '/', element: <HomePage /> },
      { path: '*', element: <NotFoundPage /> },
    ],
  },
])
