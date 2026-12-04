import { ArrowLeft, Sparkles } from 'lucide-react'

const categories = [
  { title: 'بناتي', subtitle: 'ستايلات لكل يوم', symbol: '🎀', tone: 'rose' },
  { title: 'ولادي', subtitle: 'راحة وشياكة', symbol: '🧢', tone: 'blue' },
  { title: 'بيبي', subtitle: 'نعومة من أول يوم', symbol: '🧸', tone: 'sand' },
  { title: 'إكسسوارات', subtitle: 'تفاصيل تكمل اللوك', symbol: '🎒', tone: 'lavender' },
]

export function HomePage() {
  return (
    <>
      <section className="hero">
        <div className="hero-copy">
          <span className="eyebrow"><Sparkles size={15} /> اختيارات معمولة بحب</span>
          <h1>كل يوم حكاية<br /><em>ستايل جديد</em> لصغيرك</h1>
          <p>اكتشفي قطع مريحة وشكلها يفرّح، واختاري اللي يناسب مغامراتهم كل يوم.</p>
          <a className="primary-button" href="#categories">اكتشفي مجموعتنا <ArrowLeft size={18} /></a>
          <div className="hero-note"><span>✳</span> اختيارات حلوة، وراحة طول اليوم</div>
        </div>
        <div className="hero-art" aria-label="رسمة توضيحية لملابس أطفال">
          <div className="art-orbit orbit-one" />
          <div className="art-orbit orbit-two" />
          <div className="art-sun">✳</div>
          <div className="art-card card-back"><span>NEW</span><div className="shirt shirt-blue" /></div>
          <div className="art-card card-front"><span>Little joys</span><div className="shirt shirt-peach" /></div>
          <div className="art-sticker">made<br />with love ♡</div>
        </div>
      </section>

      <section className="section categories-section" id="categories">
        <div className="section-heading">
          <div><span className="eyebrow">اختاري اللي بتحبيه</span><h2>تسوقي حسب القسم</h2></div>
          <a href="#new-arrivals">كل الأقسام <ArrowLeft size={16} /></a>
        </div>
        <div className="category-grid">
          {categories.map((category) => (
            <a className={`category-card ${category.tone}`} href="#new-arrivals" key={category.title}>
              <span className="category-symbol">{category.symbol}</span>
              <span className="category-info"><strong>{category.title}</strong><small>{category.subtitle}</small></span>
              <span className="category-arrow"><ArrowLeft size={17} /></span>
            </a>
          ))}
        </div>
      </section>

      <section className="section welcome-strip" id="new-arrivals">
        <span className="welcome-icon">♡</span>
        <div><span className="eyebrow">قريبًا على مطرحك</span><h2>تشكيلة جديدة مستنياكي</h2><p>بنجهزلك تجربة تسوق أسهل ومجموعات تختاري منها براحتك.</p></div>
      </section>
    </>
  )
}
