import { Link } from 'react-router-dom'

export function NotFoundPage() {
  return (
    <section className="not-found">
      <span>404</span>
      <h1>الصفحة دي مش موجودة</h1>
      <p>ممكن تكون اتنقلت أو الرابط مش صحيح.</p>
      <Link className="primary-button" to="/">ارجعي للرئيسية</Link>
    </section>
  )
}
