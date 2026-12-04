import { createContext, useContext, useEffect, useMemo, useState, type ReactNode } from 'react'

export type CartLine = {
  variantId: number
  productSlug: string
  productName: string
  imageUrl: string | null
  attributes: { attribute: string | null; value: string }[]
  unitPricePiastres: number
  quantity: number
  inStock: boolean
  isDemo: boolean
}

type CartContextValue = {
  items: CartLine[]
  itemCount: number
  subtotalPiastres: number
  addItem: (item: Omit<CartLine, 'quantity'>, quantity?: number) => void
  updateQuantity: (variantId: number, quantity: number) => void
  removeItem: (variantId: number) => void
  clearCart: () => void
}

const CartContext = createContext<CartContextValue | null>(null)
const STORAGE_KEY = 'matrahak.cart.v1'

export function CartProvider({ children }: { children: ReactNode }) {
  const [items, setItems] = useState<CartLine[]>(() => {
    try {
      const stored = localStorage.getItem(STORAGE_KEY)
      return stored ? JSON.parse(stored) as CartLine[] : []
    } catch {
      return []
    }
  })

  useEffect(() => {
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(items))
    } catch {
      // Cart remains usable for the current tab if browser storage is unavailable.
    }
  }, [items])

  const value = useMemo<CartContextValue>(() => ({
    items,
    itemCount: items.reduce((total, item) => total + item.quantity, 0),
    subtotalPiastres: items.reduce((total, item) => total + item.unitPricePiastres * item.quantity, 0),
    addItem: (item, quantity = 1) => setItems((current) => {
      const existing = current.find((line) => line.variantId === item.variantId)
      if (existing) return current.map((line) => line.variantId === item.variantId
        ? { ...line, quantity: Math.min(10, line.quantity + quantity) }
        : line)
      return [...current, { ...item, quantity: Math.min(10, quantity) }]
    }),
    updateQuantity: (variantId, quantity) => setItems((current) => current
      .map((line) => line.variantId === variantId ? { ...line, quantity: Math.max(1, Math.min(10, quantity)) } : line)),
    removeItem: (variantId) => setItems((current) => current.filter((line) => line.variantId !== variantId)),
    clearCart: () => setItems([]),
  }), [items])

  return <CartContext.Provider value={value}>{children}</CartContext.Provider>
}

export function useCart() {
  const context = useContext(CartContext)
  if (!context) throw new Error('useCart must be used inside CartProvider')
  return context
}
