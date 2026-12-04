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

function restoreCart(raw: string | null): CartLine[] {
  if (!raw) return []

  try {
    const parsed: unknown = JSON.parse(raw)
    if (!Array.isArray(parsed)) return []

    const restored = new Map<number, CartLine>()
    for (const candidate of parsed) {
      if (!candidate || typeof candidate !== 'object') continue
      const line = candidate as Partial<CartLine>
      if (
        !Number.isSafeInteger(line.variantId) || (line.variantId ?? 0) < 1 ||
        typeof line.productSlug !== 'string' || !line.productSlug.trim() ||
        typeof line.productName !== 'string' || !line.productName.trim() ||
        !(line.imageUrl === null || typeof line.imageUrl === 'string') ||
        !Number.isSafeInteger(line.unitPricePiastres) || (line.unitPricePiastres ?? -1) < 0 ||
        !Number.isInteger(line.quantity) || (line.quantity ?? 0) < 1 ||
        typeof line.inStock !== 'boolean' || typeof line.isDemo !== 'boolean' ||
        !Array.isArray(line.attributes) ||
        !line.attributes.every((attribute) =>
          attribute && typeof attribute.value === 'string' &&
          (attribute.attribute === null || typeof attribute.attribute === 'string'),
        )
      ) continue

      const validLine = line as CartLine
      const existing = restored.get(validLine.variantId)
      restored.set(validLine.variantId, existing
        ? { ...existing, ...validLine, quantity: Math.min(10, existing.quantity + validLine.quantity) }
        : { ...validLine, quantity: Math.min(10, validLine.quantity) })
    }

    return Array.from(restored.values())
  } catch {
    return []
  }
}

const clampQuantity = (quantity: number) => Math.max(1, Math.min(10, Math.trunc(quantity) || 1))

export function CartProvider({ children }: { children: ReactNode }) {
  const [items, setItems] = useState<CartLine[]>(() => {
    try {
      return restoreCart(localStorage.getItem(STORAGE_KEY))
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
      const amount = clampQuantity(quantity)
      const existing = current.find((line) => line.variantId === item.variantId)
      if (existing) return current.map((line) => line.variantId === item.variantId
        ? { ...line, ...item, quantity: Math.min(10, line.quantity + amount) }
        : line)
      return [...current, { ...item, quantity: amount }]
    }),
    updateQuantity: (variantId, quantity) => setItems((current) => current
      .map((line) => line.variantId === variantId ? { ...line, quantity: clampQuantity(quantity) } : line)),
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
