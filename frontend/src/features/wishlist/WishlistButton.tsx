import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Heart } from 'lucide-react'
import { useNavigate } from 'react-router-dom'

type WishlistData = { data: { slug: string }[] }

export function WishlistButton({ slug }: { slug: string }) {
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const account = useQuery({
    queryKey: ['customer-session'],
    queryFn: async () => {
      const response = await fetch('/account-api/me', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      if (!response.ok) return null
      return response.json()
    },
    staleTime: 30_000,
    retry: false,
  })
  const wishlist = useQuery({
    queryKey: ['customer-wishlist'],
    queryFn: async () => {
      const response = await fetch('/account-api/wishlist', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      if (!response.ok) throw new Error('تعذر تحميل المفضلة')
      return response.json() as Promise<WishlistData>
    },
    enabled: Boolean(account.data),
  })
  const mutation = useMutation({
    mutationFn: async () => {
      const csrfResponse = await fetch('/account-api/csrf', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      const csrfPayload = await csrfResponse.json()
      const saved = wishlist.data?.data.some((item) => item.slug === slug) ?? false
      const response = await fetch('/account-api/wishlist/' + encodeURIComponent(slug), {
        method: saved ? 'DELETE' : 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfPayload.csrf_token },
      })
      if (response.status === 401) throw new Error('LOGIN_REQUIRED')
      if (!response.ok) throw new Error('تعذر تحديث المفضلة')
      return response.json()
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['customer-wishlist'] }),
  })
  const saved = wishlist.data?.data.some((item) => item.slug === slug) ?? false

  return (
    <button
      type="button"
      className={saved ? 'wishlist-button saved' : 'wishlist-button'}
      aria-label={saved ? 'إزالة من المفضلة' : 'إضافة للمفضلة'}
      aria-pressed={saved}
      disabled={account.isPending || mutation.isPending}
      onClick={(event) => {
        event.preventDefault()
        event.stopPropagation()
        if (!account.data) {
          navigate('/account')
          return
        }
        mutation.mutate(undefined, { onError: (error) => {
          if (error instanceof Error && error.message === 'LOGIN_REQUIRED') navigate('/account')
        } })
      }}
    >
      <Heart size={18} fill={saved ? 'currentColor' : 'none'} />
    </button>
  )
}
