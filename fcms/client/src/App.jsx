import {useState,useEffect,useCallback} from 'react';
import {LayoutDashboard,Users,CalendarCheck,Bell,Clock,Building2,LogOut,Menu,Video,UserSearch,Download,Search,ArrowRight,CalendarPlus,CheckCircle2,Hourglass,ClipboardList,CalendarDays,ChevronRight,GraduationCap,ArrowUpRight} from 'lucide-react';
const API=import.meta.env.VITE_API_URL||'/api';
const api=async(p,o={})=>{let r;try{r=await fetch(API+p,{...o,headers:{'Content-Type':'application/json',Authorization:'Bearer '+(localStorage.getItem('t')||'')},body:o.body&&JSON.stringify(o.body)})}
 catch(e){if(e instanceof TypeError)throw new Error('Cannot reach FCMS API. Start the project with `npm run dev` and check the API startup output.',{cause:e});throw e}
 const d=await r.json().catch(()=>({}));if(r.status===401&&localStorage.getItem('t')){localStorage.removeItem('t');location.reload()}if(!r.ok)throw new Error(d.error||(r.status>=500?'The FCMS API is unavailable or still starting.':'Request failed ('+r.status+')'));return d};
const fmt=d=>new Date(d).toLocaleString([],{dateStyle:'medium',timeStyle:'short'});
const localDate=()=>{const d=new Date();return `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`};
const DAYS=['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
const LANDING_SLIDES=[
 {src:'/wmsu-campus.png',alt:'Western Mindanao State University campus',phoneKicker:'YOUR NEXT STEP',phoneMessage:'Find the right faculty for your question.',phoneAction:'Explore directory'},
 {src:'/consultation-meeting-4k.jpg',alt:'A faculty member meeting with a student',phoneKicker:'FACULTY SUPPORT',phoneMessage:'Talk with faculty about your next step.',phoneAction:'Book a consultation'},
 {src:'/students-study.jpg',alt:'Students collaborating around a laptop',phoneKicker:'STUDY TOGETHER',phoneMessage:'Find support from your campus community.',phoneAction:'Browse faculty'},
 {src:'/university-library.jpg',alt:'Shelves in a university library',phoneKicker:'A PLACE TO FOCUS',phoneMessage:'Plan your next step with expert guidance.',phoneAction:'Get guidance'},
 {src:'/campus-classroom.jpg',alt:'Students listening to a teacher in a classroom',phoneKicker:'LEARN WITH CONFIDENCE',phoneMessage:'Ask questions and make a plan.',phoneAction:'Book a time'}
];
const Pill=({s})=><span className={'pill '+s}>{s.replace('_',' ').toLowerCase().replace(/^./,c=>c.toUpperCase())}</span>;
const Msg=({m})=>m?<div role="alert" className={'msg '+(m.err?'err':'ok')}>{m.text}</div>:null;
const Spin=()=><div className="spin" role="status" aria-label="Loading"/>;
const Avatar=({u})=>u.avatarUrl?<img className="avatar" src={u.avatarUrl} alt=""/>:<div className="avatar" aria-hidden>{u.name.split(' ').map(w=>w[0]).slice(0,2).join('')}</div>;
const Modal=({title,onClose,children})=><div className="modal" onClick={onClose}><div className="card" role="dialog" aria-modal="true" aria-label={title} onClick={e=>e.stopPropagation()}><h2>{title}</h2>{children}</div></div>;
function useLoad(path,deps=[]){const[d,setD]=useState(null);const[err,setErr]=useState();const load=useCallback(()=>api(path).then(setD).catch(e=>setErr(e.message)),[path]);useEffect(()=>{load()},[load,...deps]);return[d,load,err]}

function Landing({onMode}){
 const[activeSlide,setActiveSlide]=useState(0),[paused,setPaused]=useState(false),slide=LANDING_SLIDES[activeSlide];
 useEffect(()=>{if(paused||window.matchMedia('(prefers-reduced-motion: reduce)').matches)return;const timer=window.setInterval(()=>setActiveSlide(index=>(index+1)%LANDING_SLIDES.length),5500);return()=>window.clearInterval(timer)},[activeSlide,paused]);
 return <main className="marketing-home">
 <div className="landing-window" id="top">
  <div className="landing-content">
   <header className="landing-nav">
   <a className="landing-brand" href="#top"><span className="brand-mark">W</span><span><b>WMSU<span>.</span></b><small>FACULTY CONSULTATIONS</small></span></a>
   <nav className="landing-links" aria-label="Landing page"><a href="#top">Home</a><a href="#about">About</a><a href="#how-it-works">How it works</a><a href="#faq">FAQ</a></nav>
    <div className="landing-nav-actions"><button className="landing-login" onClick={()=>onMode('in')}>Log in</button><button className="landing-signup" onClick={()=>onMode('signup')}>Create account</button></div>
   </header>
  <section className="landing-hero">
   <div className="landing-copy"><span className="landing-kicker"><i/> STUDENT CONSULTATION PORTAL</span><h1>Better conversations start with <em>one question.</em></h1>
    <p>Connect with WMSU faculty, find a time that works, and keep your consultation details together.</p>
    <div className="landing-ctas"><button className="landing-primary" onClick={()=>onMode('signup')}>Find your next step <ArrowRight size={17}/></button><button className="landing-secondary" onClick={()=>onMode('in')}>Sign in</button></div>
    <div className="landing-note"><GraduationCap size={17}/><span>Thoughtful guidance starts with a conversation.</span></div>
    </div>
    <div className="landing-visual"><div className="visual-accent-backdrop"/>
     <div className="campus-frame" role="group" aria-label="Homepage photo slideshow" onMouseEnter={()=>setPaused(true)} onMouseLeave={()=>setPaused(false)} onFocusCapture={()=>setPaused(true)} onBlurCapture={e=>{if(!e.currentTarget.contains(e.relatedTarget))setPaused(false)}}>
      {LANDING_SLIDES.map((item,index)=><img key={item.src} className={index===activeSlide?'is-active':''} src={item.src} alt={index===activeSlide?item.alt:''} aria-hidden={index!==activeSlide}/>)}
      <div className="hero-carousel-controls" role="group" aria-label="Homepage photo controls">
       <button type="button" className="hero-carousel-arrow hero-carousel-prev" aria-label="Previous homepage photo" onClick={()=>setActiveSlide(index=>(index+LANDING_SLIDES.length-1)%LANDING_SLIDES.length)}><ArrowRight size={13}/></button>
       <div className="hero-carousel-dots">{LANDING_SLIDES.map((item,index)=><button type="button" key={item.src} className="hero-carousel-dot" aria-label={`Show photo ${index+1}: ${item.alt}`} aria-pressed={index===activeSlide} onClick={()=>setActiveSlide(index)}/>)}</div>
       <button type="button" className="hero-carousel-arrow" aria-label="Next homepage photo" onClick={()=>setActiveSlide(index=>(index+1)%LANDING_SLIDES.length)}><ArrowRight size={13}/></button>
      </div>
     </div>
     <div className="faculty-float"><span><UserSearch size={18}/></span><div><b>Find your faculty</b><small>Browse by department</small></div></div>
     <div className="booking-float"><span className="booking-symbol"><CalendarCheck size={17}/></span><div><b>Book a consultation</b><small>Online or face-to-face</small></div></div>
     <div className="phone-preview" aria-hidden="true"><div className="phone-speaker"/><span className="phone-brand">WMSU <i>FCMS</i></span><small key={`kicker-${activeSlide}`}>{slide.phoneKicker}</small><b key={`message-${activeSlide}`}>{slide.phoneMessage}</b><div className="phone-action" key={`action-${activeSlide}`}>{slide.phoneAction} <ArrowUpRight size={12}/></div><div className="phone-mini-row"><CalendarDays size={15}/><span>Consultations<br/><small>Keep requests organized</small></span></div></div>
    </div>
   </section>
   <section className="landing-highlights" aria-label="Consultation tools">
    <article><span><UserSearch size={19}/></span><div><b>Find faculty</b><small>Explore departments and expertise.</small></div></article>
    <article><span><CalendarPlus size={19}/></span><div><b>Choose a time</b><small>See availability before you request.</small></div></article>
    <article><span><Bell size={19}/></span><div><b>Stay informed</b><small>Follow requests and appointment updates.</small></div></article>
    <article><span><CheckCircle2 size={19}/></span><div><b>Keep it together</b><small>Consultation details in one place.</small></div></article>
   </section>
   <section className="landing-about" id="about">
    <div className="landing-about-image"><img src="/wmsu-campus.png" alt="Western Mindanao State University campus"/><span><Building2 size={16}/> Support across your campus</span></div>
    <div className="landing-about-copy"><span className="landing-kicker">A CLEARER WAY TO CONNECT</span><h2>Make your next conversation count.</h2><p>FCMS helps students reach faculty for academic guidance, plan a consultation, and keep track of what comes next.</p>
     <ul><li><CheckCircle2 size={17}/> Browse faculty by department and expertise</li><li><CheckCircle2 size={17}/> Request online or face-to-face consultations</li><li><CheckCircle2 size={17}/> Keep appointment updates and follow-ups close</li></ul>
     <button className="landing-text-link" onClick={()=>onMode('signup')}>Get started <ArrowRight size={16}/></button>
    </div>
   </section>
   <section className="landing-services" id="how-it-works">
    <div className="landing-section-heading"><div><span className="landing-kicker">HOW FCMS WORKS</span><h2>From question to conversation.</h2></div><p>A simple place to find support, choose a time, and stay in the loop.</p></div>
    <div className="landing-service-grid">
     <article><span className="landing-step">01</span><i><UserSearch size={22}/></i><h3>Discover faculty</h3><p>Explore faculty profiles, departments, and areas of expertise.</p><button className="landing-card-link" onClick={()=>onMode('signup')}>Create an account <ArrowRight size={14}/></button></article>
     <article><span className="landing-step">02</span><i><CalendarCheck size={22}/></i><h3>Request a time</h3><p>Choose an available slot and share what you would like to discuss.</p><button className="landing-card-link" onClick={()=>onMode('signup')}>Plan a consultation <ArrowRight size={14}/></button></article>
     <article><span className="landing-step">03</span><i><Bell size={22}/></i><h3>Follow through</h3><p>See updates, meeting details, notes, and your next steps in one place.</p><button className="landing-card-link" onClick={()=>onMode('signup')}>Stay connected <ArrowRight size={14}/></button></article>
    </div>
   </section>
   <section className="landing-cta" id="benefits">
    <img src="/consultation-meeting-4k.jpg" alt="A faculty member talking with a student"/>
    <div className="landing-cta-copy"><span className="landing-kicker">YOUR NEXT STEP STARTS HERE</span><h2>Good guidance can change the way forward.</h2><p>Start a conversation with a faculty member who can help you think through what comes next.</p><button className="landing-primary" onClick={()=>onMode('signup')}>Create your account <ArrowRight size={17}/></button></div>
   </section>
   <section className="landing-faq" id="faq"><div><span className="landing-kicker">QUESTIONS?</span><h2>Who can use FCMS?</h2></div><p>WMSU students can create an account to find faculty and request a consultation. Faculty and staff accounts are managed by university administrators.</p><button className="landing-text-link" onClick={()=>onMode('in')}>Sign in <ArrowRight size={15}/></button></section>
   <footer className="landing-footer"><a className="landing-brand" href="#top"><span className="brand-mark">W</span><span><b>WMSU<span>.</span></b><small>FACULTY CONSULTATIONS</small></span></a><span>Connect. Consult. Move forward.</span><a href="#top">Back to top ↑</a></footer>
  </div>
 </div>
</main>}

function Login({onLogin}){const[f,setF]=useState({firstName:'',lastName:'',email:'',password:'',confirm:''}),[m,setM]=useState(),[mode,setMode]=useState('home'),[otp,setOtp]=useState('');
 const switchMode=next=>{setM();setMode(next)};
 const go=async e=>{e.preventDefault();setM();try{
  if(mode==='in'){const r=await api('/auth/login',{method:'POST',body:f});localStorage.setItem('t',r.token);onLogin(r.user)}
  else if(mode==='signup'){const firstName=f.firstName.trim(),lastName=f.lastName.trim();if(!firstName||!lastName)return setM({err:1,text:'Enter both your first and last name'});if(f.password!==f.confirm)return setM({err:1,text:'Your passwords do not match'});const r=await api('/auth/register',{method:'POST',body:{name:`${firstName} ${lastName}`,email:f.email,password:f.password}});localStorage.setItem('t',r.token);onLogin(r.user)}
  else if(mode==='forgot'){await api('/auth/forgot',{method:'POST',body:{email:f.email}});setM({text:'If that email exists, a six-digit verification code was sent. Check your inbox and spam folder.'});setMode('reset')}
  else{if(f.password!==f.confirm)return setM({err:1,text:'Your passwords do not match'});await api('/auth/reset',{method:'POST',body:{email:f.email,code:otp,password:f.password}});setM({text:'Password updated. Sign in.'});setMode('in');setOtp('');setF({...f,password:'',confirm:''})}}catch(e){setM({err:1,text:e.message})}};
 if(mode==='home')return <Landing onMode={switchMode}/>;
 const title=mode==='signup'?'Create your account':mode==='forgot'?'Reset your password':mode==='reset'?'Verify your email':'Welcome back!';
 const subtitle=mode==='signup'?'Your student account is ready as soon as you sign up.':mode==='in'?'Sign in to your account to continue.':mode==='reset'?'Enter the six-digit code sent to your email and choose a new password.':'Follow the prompts below to access your account.';
 return <main className={`login login-${mode}`}><section className="login-story">
 <section className="login-panel"><form className="card login-card" onSubmit={go}>
  <div className="login-card-brand"><span className="brand-mark">W</span><span><b>WMSU FCMS</b><small>STUDENT CONSULTATION PORTAL</small></span></div>
  <div className="welcome"><span className="eyebrow">{mode==='signup'?'JOIN THE WMSU COMMUNITY':mode==='in'?'YOUR UNIVERSITY, CONNECTED':'ACCOUNT SUPPORT'}</span><h2>{title}</h2><p>{subtitle}</p></div>
  <Msg m={m}/>
  {mode==='signup'&&<div className="signup-name-fields"><div><label htmlFor="signup-first-name">First name</label><input id="signup-first-name" autoComplete="given-name" maxLength={50} placeholder="First name" required value={f.firstName} onChange={e=>setF({...f,firstName:e.target.value})}/></div><div><label htmlFor="signup-last-name">Last name</label><input id="signup-last-name" autoComplete="family-name" maxLength={49} placeholder="Last name" required value={f.lastName} onChange={e=>setF({...f,lastName:e.target.value})}/></div></div>}
  <label htmlFor="e">University email</label><input id="e" type="email" autoComplete="email" placeholder="name@wmsu.edu.ph" required value={f.email} onChange={e=>setF({...f,email:e.target.value})}/>
  {mode==='reset'&&<><label htmlFor="otp">Six-digit email code</label><input id="otp" type="text" inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{6}" maxLength={6} placeholder="123456" required value={otp} onChange={e=>setOtp(e.target.value.replace(/\D/g,'').slice(0,6))}/></>}
  {mode!=='forgot'&&<><label htmlFor="p">{mode==='reset'?'New password':'Password'}</label><input id="p" type="password" autoComplete={mode==='in'?'current-password':'new-password'} required minLength={mode==='signup'||mode==='reset'?8:1} maxLength={72} placeholder="Enter your password" value={f.password} onChange={e=>setF({...f,password:e.target.value})}/></>}
  {(mode==='signup'||mode==='reset')&&<><label htmlFor="confirm-password">Confirm password</label><input id="confirm-password" type="password" autoComplete="new-password" minLength={8} maxLength={72} placeholder="Enter your password again" required value={f.confirm} onChange={e=>setF({...f,confirm:e.target.value})}/></>}
  {mode==='in'&&<div className="login-options"><label className="remember"><input type="checkbox"/> Remember me</label><button type="button" className="text-button" onClick={()=>switchMode('forgot')}>Forgot password?</button></div>}
  <button className="btn login-submit">{mode==='in'?'Sign in':mode==='signup'?'Create account':mode==='forgot'?'Send verification code':'Verify code and reset password'}<ArrowRight size={17}/></button>
  {mode==='in'&&<><div className="login-divider"><span>or</span></div><p className="login-switch">Don't have an account? <button type="button" onClick={()=>switchMode('signup')}>Register now</button></p></>}
  {mode==='signup'&&<p className="login-switch">Already have an account? <button type="button" onClick={()=>switchMode('in')}>Sign in</button></p>}
  {mode==='signup'&&<p className="login-help">Faculty and administrator accounts are created by university staff.</p>}
  {mode!=='in'&&mode!=='signup'&&<button type="button" className="btn alt login-back" onClick={()=>switchMode('in')}>Back to sign in</button>}
  {mode==='in'&&<p className="login-help">Faculty and staff? Contact your university administrator.</p>}
 </form></section>
 <aside className="login-art" aria-label="WMSU consultation support">
  <button type="button" className="auth-home" onClick={()=>switchMode('home')}>Back to home <ArrowUpRight size={15}/></button>
  <img src="/consultation-meeting-4k.jpg" alt="A faculty member meeting with a student"/>
  <div className="login-art-copy"><span>WMSU STUDENT SERVICES</span><p>Connect. Consult.<br/><b>Move forward.</b></p></div>
 </aside>
 </section></main>}

function Dashboard({user,go}){const[s]=useLoad('/stats'),[a]=useLoad('/appointments'),[selectedId,setSelectedId]=useState(null),[weekOffset,setWeekOffset]=useState(0);if(!s)return <Spin/>;const b=s.byStatus,n=k=>b[k]||0;
 const cards=user.role==='ADMIN'?[['Students',s.students,Users,'violet'],['Faculty',s.faculty,UserSearch,'gold'],['Departments',s.departments,Building2,'blue'],['Total consultations',s.total,ClipboardList,'green']]
  :[['Total requests',s.total,ClipboardList,'accent'],['Approved',n('APPROVED'),CheckCircle2,'green'],['Pending',n('PENDING'),Hourglass,'gold'],['Completed',n('COMPLETED'),CalendarCheck,'blue']];
 const appointments=(a||[]).filter(x=>x?.startsAt).slice().sort((x,y)=>new Date(x.startsAt)-new Date(y.startsAt));
 const weekStart=new Date();weekStart.setHours(0,0,0,0);weekStart.setDate(weekStart.getDate()-((weekStart.getDay()+6)%7)+(weekOffset*7));
 const weekDates=Array.from({length:7},(_,i)=>{const date=new Date(weekStart);date.setDate(date.getDate()+i);return date});
 const weekEnd=new Date(weekStart);weekEnd.setDate(weekEnd.getDate()+7);
 const weekAppointments=appointments.filter(x=>{const starts=new Date(x.startsAt);return starts>=weekStart&&starts<weekEnd&&!['CANCELLED','REJECTED'].includes(x.status)});
 const selected=weekAppointments.find(x=>x.id===selectedId)||weekAppointments[0];
 const weekCounts=weekDates.map(date=>weekAppointments.filter(x=>new Date(x.startsAt).toDateString()===date.toDateString()).length);
 const maxWeekCount=Math.max(1,...weekCounts);
 const recent=appointments.slice().sort((x,y)=>new Date(y.startsAt)-new Date(x.startsAt)).slice(0,4);
 const weekLast=new Date(weekStart);weekLast.setDate(weekLast.getDate()+6);
 const weekLabel=`${weekStart.toLocaleDateString([],{month:'short',day:'numeric'})} – ${weekLast.toLocaleDateString([],{month:'short',day:'numeric',year:'numeric'})}`;
 const actions=user.role==='STUDENT'?[['Browse faculty','faculty',UserSearch],['Book a consultation','faculty',CalendarPlus],['My appointments','appts',CalendarDays]]
  :user.role==='FACULTY'?[['Review requests','appts',CalendarCheck],['Manage availability','avail',Clock]]
  :[['All consultations','appts',CalendarCheck],['Manage users','users',Users],['Departments','depts',Building2]];
 const addAction=user.role==='STUDENT'?['Book a consultation','faculty']:user.role==='FACULTY'?['Manage availability','avail']:['View consultations','appts'];
 const attendee=x=>user.role==='STUDENT'?x.faculty?.name||'Faculty member':x.student?.name||'Student';
 return <>
  <section className="dashboard-hero"><div><span className="eyebrow">FACULTY CONSULTATION MANAGEMENT SYSTEM</span><h1>Welcome back, {user.name.split(' ')[0]}!</h1><p>Your consultation journey starts here.</p></div>
   <button className="hero-cta" onClick={()=>go(addAction[1])}>{addAction[0]} <ArrowRight size={17}/></button>
  </section>
  <div className="stat-grid">{cards.map(([l,v,I,color])=><div key={l} className="card stat-card"><span className={'stat-icon '+color}><I size={19}/></span><div><span className="stat-label">{l}</span><b>{v??0}</b></div></div>)}</div>
  <div className="dashboard-columns">
   <section className="card dashboard-card calendar-card"><div className="section-heading"><div><span className="eyebrow">YOUR SCHEDULE</span><h2>Weekly consultations</h2></div><button className="link-button" onClick={()=>go('appts')}>View all <ChevronRight size={16}/></button></div>
    <div className="calendar-toolbar"><div className="calendar-range"><button className="calendar-nav-btn" aria-label="Previous week" onClick={()=>setWeekOffset(offset=>offset-1)}><ChevronRight size={16}/></button><b>{weekLabel}</b><button className="calendar-nav-btn next-week" aria-label="Next week" onClick={()=>setWeekOffset(offset=>offset+1)}><ChevronRight size={16}/></button></div><button className="calendar-today" onClick={()=>setWeekOffset(0)}>This week</button></div>
    <div className="week-calendar-scroll"><div className="week-calendar">{weekDates.map((date,index)=>{const items=weekAppointments.filter(x=>new Date(x.startsAt).toDateString()===date.toDateString());return <section className="week-day" key={date.toISOString()} aria-label={date.toLocaleDateString([],{weekday:'long',month:'long',day:'numeric'})}>
      <div className={'week-day-heading'+(date.toDateString()===new Date().toDateString()?' today':'')}><span>{date.toLocaleDateString([],{weekday:'short'})}</span><b>{date.getDate()}</b></div>
      <div className="week-day-events">{items.length?items.map(x=><button type="button" className={'week-event status-'+x.status.toLowerCase().replace('_','-')+(selected?.id===x.id?' selected':'')} key={x.id} aria-pressed={selected?.id===x.id} onClick={()=>setSelectedId(x.id)}><small>{new Date(x.startsAt).toLocaleTimeString([],{hour:'numeric',minute:'2-digit'})}</small><b>{x.subject}</b><span>{attendee(x)}</span></button>):<span className="week-empty">No consultations</span>}</div>
     </section>})}</div></div>
   </section>
   <aside className="card dashboard-card appointment-panel"><div className="section-heading"><div><span className="eyebrow">APPOINTMENT</span><h2>Selected consultation</h2></div><CalendarCheck size={19} className="panel-heading-icon"/></div>
    {selected?<><div className="appointment-status"><Pill s={selected.status}/><span>{selected.type==='ONLINE'?'Online':'Face-to-face'}</span></div><h3 className="selected-subject">{selected.subject}</h3>
     <div className="appointment-details"><div><Clock size={16}/><span><b>{new Date(selected.startsAt).toLocaleDateString([],{weekday:'short',month:'short',day:'numeric',year:'numeric'})}</b><small>{new Date(selected.startsAt).toLocaleTimeString([],{hour:'numeric',minute:'2-digit'})}</small></span></div><div><Users size={16}/><span><b>{attendee(selected)}</b><small>{user.role==='STUDENT'?'Faculty member':'Student'}</small></span></div>
      {selected.type==='FACE_TO_FACE'&&(selected.location||selected.faculty?.office)&&<div><Building2 size={16}/><span><b>{selected.location||selected.faculty?.office}</b><small>Meeting location</small></span></div>}
      {selected.description&&<p className="appointment-description">{selected.description}</p>}
     </div>
     <div className="appointment-panel-actions">{selected.status==='APPROVED'&&selected.meetUrl&&<a className="btn sm" href={selected.meetUrl} target="_blank" rel="noreferrer"><Video size={14}/> Join meeting</a>}<button className="btn sm alt" onClick={()=>go('appts')}>Manage appointment <ArrowRight size={14}/></button></div>
    </>:<div className="empty schedule-empty"><CalendarDays size={28}/><span>No consultations this week.</span><button className="link-button" onClick={()=>go(user.role==='STUDENT'?'faculty':user.role==='FACULTY'?'avail':'appts')}>{user.role==='STUDENT'?'Find a faculty member':user.role==='FACULTY'?'Set your availability':'View consultations'} <ArrowRight size={14}/></button></div>}
   </aside>
  </div>
  <div className="dashboard-lower-grid">
   <section className="card dashboard-card recent-card"><div className="section-heading"><div><span className="eyebrow">LATEST UPDATES</span><h2>Recent consultations</h2></div><button className="link-button" onClick={()=>go('appts')}>View all <ChevronRight size={16}/></button></div>
    {recent.length?recent.map(x=><article className="recent-consultation" key={x.id}><span className="recent-date">{new Date(x.startsAt).toLocaleDateString([],{month:'short',day:'numeric'})}</span><div><b>{x.subject}</b><small>{attendee(x)} · {new Date(x.startsAt).toLocaleTimeString([],{hour:'numeric',minute:'2-digit'})}</small></div><Pill s={x.status}/></article>):<div className="empty">No consultations to show yet.</div>}
   </section>
   <section className="card dashboard-card activity-card"><div className="section-heading"><div><span className="eyebrow">ACTIVITY</span><h2>This week</h2></div><span className="activity-total">{weekAppointments.length} total</span></div>
    <div className="activity-chart" aria-label="Consultations by weekday">{weekDates.map((date,index)=><div className="activity-day" key={date.toISOString()}><div className="activity-bar-track"><span style={{height:weekCounts[index]?`${Math.max(10,weekCounts[index]/maxWeekCount*100)}%`:'0%'}}/></div><b>{weekCounts[index]}</b><small>{date.toLocaleDateString([],{weekday:'short'})}</small></div>)}</div>
    {user.role==='ADMIN'&&<div className="top-faculty"><span className="eyebrow">MOST REQUESTED FACULTY</span>{s.topFaculty?.length?s.topFaculty.slice(0,3).map((t,i)=><div className="faculty-rank" key={t.name}><span className="rank-number">{String(i+1).padStart(2,'0')}</span><span className="rank-name">{t.name}<small>Faculty consultations</small></span><b>{t.count}</b></div>):<div className="empty">No consultation activity yet.</div>}</div>}
   </section>
   <section className="card dashboard-card quick-card"><div className="section-heading"><div><span className="eyebrow">GET THINGS DONE</span><h2>Quick actions</h2></div></div>
    <div className="quick-actions">{actions.map(([label,page,I])=><button key={label} className="quick-action" onClick={()=>go(page)}><span><I size={17}/></span><b>{label}</b><ChevronRight size={15}/></button>)}</div>
   </section>
  </div>
 </>}

function Directory({user}){const[q,setQ]=useState(''),[dep,setDep]=useState(''),[deps]=useLoad('/departments'),[list]=useLoad(`/faculty?search=${encodeURIComponent(q)}&departmentId=${dep}`,[q,dep]),[pick,setPick]=useState();
 return <><h1>Faculty directory</h1><div className="row"><input aria-label="Search by name" placeholder="Search by name" value={q} onChange={e=>setQ(e.target.value)}/>
  <select aria-label="Department" value={dep} onChange={e=>setDep(e.target.value)}><option value="">All departments</option>{deps?.map(d=><option key={d.id} value={d.id}>{d.name}</option>)}</select></div>
  {!list?<Spin/>:!list.length?<div className="empty">No faculty match your search.</div>:<div className="fgrid">{list.map(f=><div className="card" key={f.id}><div className="fac"><Avatar u={f}/><div><h3>{f.name}</h3><p>{f.department?.name||'—'}</p><p>{f.office}</p></div></div>
   <p style={{fontSize:'.85rem'}}>{f.availability.length?f.availability.map(a=>`${DAYS[a.dayOfWeek].slice(0,3)} ${a.startTime}–${a.endTime} (${a.slotMinutes} min)`).join(' · '):'No availability set'}</p>
   {user.role==='STUDENT'&&<button className="btn" disabled={!f.availability.length} onClick={()=>setPick(f)}>Book</button>}</div>)}</div>}
  {pick&&<Book f={pick} onClose={()=>setPick()}/>}</>}

function Book({f,onClose}){
 const[d,setD]=useState(''),[slots,setSlots]=useState([]),[t,setT]=useState(''),[slotLoading,setSlotLoading]=useState(false),[slotError,setSlotError]=useState(),[x,setX]=useState({subject:'',description:'',type:'ONLINE',location:''}),[m,setM]=useState(),[done,setDone]=useState();
 useEffect(()=>{
  let current=true;
  setT('');setSlots([]);setSlotError();setM();
  if(!d){setSlotLoading(false);return()=>{current=false}}
  setSlotLoading(true);
  api(`/faculty/${f.id}/slots?date=${d}`).then(data=>{if(current)setSlots(data)}).catch(e=>{if(current)setSlotError(e.message)}).finally(()=>{if(current)setSlotLoading(false)});
  return()=>{current=false};
 },[d,f.id]);
 const submit=async e=>{e.preventDefault();setM();try{setDone(await api('/appointments',{method:'POST',body:{...x,facultyId:f.id,date:d,time:t}}))}catch(e){setM({err:1,text:e.message})}};
 const schedule=f.availability.map(a=>`${DAYS[a.dayOfWeek].slice(0,3)} ${a.startTime}–${a.endTime} (${a.slotMinutes} min)`).join(' · ');
 const selectedSlot=slots.find(s=>s.time===t);
 if(done){const duration=Math.round((new Date(done.endsAt)-new Date(done.startsAt))/60000);return <Modal title="Consultation request sent" onClose={onClose}>
  <p>Your request is pending faculty approval. Here are the details:</p><div className="booking-summary">
   <div><small>Faculty</small><b>{f.name}</b></div><div><small>Date and start time</small><b>{fmt(done.startsAt)}</b></div>
   <div><small>Duration</small><b>{duration} minutes</b></div><div><small>Subject</small><b>{done.subject}</b></div>
   <div><small>Format</small><b>{done.type==='ONLINE'?'Online':'Face-to-face'}</b></div>
   {done.type==='FACE_TO_FACE'&&<div><small>Location</small><b>{done.location||f.office||'To be confirmed'}</b></div>}
  </div><button className="btn" style={{marginTop:'1rem'}} onClick={onClose}>Done</button></Modal>}
 return <Modal title={`Book ${f.name}`} onClose={onClose}><form onSubmit={submit}><Msg m={m}/>
  <div className="booking-schedule"><b>Regular availability</b><span>{schedule||'No schedule has been set.'}</span></div>
  <label htmlFor="booking-date">Consultation date</label><input id="booking-date" type="date" required min={localDate()} value={d} onChange={e=>setD(e.target.value)}/>
  {d&&<>
   {slotLoading?<p role="status">Checking the schedule…</p>:slotError?<Msg m={{err:1,text:slotError}}/>:slots.length?<><label htmlFor="booking-time">Choose any start time</label>
    <input id="booking-time" type="time" required step={60} min={slots[0].time} max={slots[slots.length-1].time} value={t} onChange={e=>setT(e.target.value)}/>
    {selectedSlot?<p className="booking-hint">Available for {selectedSlot.minutes} minutes. Any free start time within the faculty’s hours is allowed.</p>:t?<p className="booking-hint error" role="alert">That time is outside the faculty’s hours or overlaps another consultation.</p>:<p className="booking-hint">Choose a free start time during the faculty’s available hours.</p>}
   </>:<p className="empty">No open times on this date. Choose another date or ask the faculty member to add availability.</p>}
  </>}
  <label htmlFor="booking-subject">What is this consultation about?</label><input id="booking-subject" required maxLength={120} placeholder="For example, academic advising" value={x.subject} onChange={e=>setX({...x,subject:e.target.value})}/>
  <label htmlFor="booking-description">Details for the faculty member</label><textarea id="booking-description" rows={3} maxLength={1500} placeholder="Share questions or background that will help prepare for the meeting." value={x.description} onChange={e=>setX({...x,description:e.target.value})}/>
  <label htmlFor="booking-type">Meeting format</label><select id="booking-type" value={x.type} onChange={e=>setX({...x,type:e.target.value,location:e.target.value==='FACE_TO_FACE'?(x.location||f.office||''):''})}><option value="ONLINE">Online (Google Meet)</option><option value="FACE_TO_FACE">Face-to-face</option></select>
  {x.type==='ONLINE'?<p className="booking-hint">The faculty member will share a Google Meet link if the request is approved.</p>:<><label htmlFor="booking-location">Meeting location</label><input id="booking-location" required maxLength={120} placeholder={f.office||'Building and room'} value={x.location} onChange={e=>setX({...x,location:e.target.value})}/></>}
  <div className="row" style={{marginTop:'1rem'}}><button className="btn" disabled={!d||!selectedSlot||slotLoading}>Send booking request</button><button type="button" className="btn alt" onClick={onClose}>Cancel</button></div></form></Modal>}

function Appointments({user}){const[st,setSt]=useState(''),[q,setQ]=useState(''),[list,load]=useLoad(`/appointments?status=${st}&search=${encodeURIComponent(q)}`,[st,q]),[m,setM]=useState(),[note,setNote]=useState(),[fb,setFb]=useState();
 const act=async(a,status,extra={})=>{setM();try{await api(`/appointments/${a.id}/status`,{method:'PATCH',body:{status,...extra}});load()}catch(e){setM({err:1,text:e.message})}};
 const approve=a=>{const meetUrl=a.type==='ONLINE'?prompt('Paste the Google Meet link (https://meet.google.com/…)',a.meetUrl||''):undefined;if(a.type==='ONLINE'&&!meetUrl)return;act(a,'APPROVED',{meetUrl,message:prompt('Message to student (optional)')||undefined})};
 const F=user.role==='FACULTY',S=user.role==='STUDENT';
 return <><h1>{user.role==='ADMIN'?'All consultations':'Appointments'}</h1><Msg m={m}/>
  <div className="row"><input aria-label="Search subject" placeholder="Search subject" value={q} onChange={e=>setQ(e.target.value)}/><select aria-label="Status" value={st} onChange={e=>setSt(e.target.value)}><option value="">All statuses</option>{['PENDING','APPROVED','REJECTED','RESCHEDULE_REQUESTED','CANCELLED','COMPLETED','NO_SHOW'].map(s=><option key={s} value={s}>{s.replace('_',' ')}</option>)}</select>
  {user.role==='ADMIN'&&<a className="btn alt" href="#" onClick={async e=>{e.preventDefault();const r=await fetch(API+'/reports/appointments.csv',{headers:{Authorization:'Bearer '+localStorage.getItem('t')}});const u=URL.createObjectURL(await r.blob());Object.assign(document.createElement('a'),{href:u,download:'consultations.csv'}).click()}}><Download size={14}/> Export CSV</a>}</div>
  {!list?<Spin/>:!list.length?<div className="empty">No consultations found.</div>:<div className="card wrap"><table className="tbl"><thead><tr><th>When</th><th>{S?'Faculty':'Student'}{user.role==='ADMIN'&&' / Faculty'}</th><th>Subject</th><th>Status</th><th>Actions</th></tr></thead><tbody>
   {list.map(a=><tr key={a.id}><td>{fmt(a.startsAt)}<br/><small>{a.type==='ONLINE'?'Online':'Face-to-face'}</small></td>
    <td>{S?a.faculty.name:a.student.name}{user.role==='ADMIN'&&<><br/><small>{a.faculty.name}</small></>}</td>
    <td>{a.subject}<br/><small>{a.description}</small>{a.facultyMessage&&<><br/><small><i>Reply: {a.facultyMessage}</i></small></>}{a.type==='FACE_TO_FACE'&&(a.location||a.faculty.office)&&<><br/><small>📍 {a.location||a.faculty.office}</small></>}{a.note&&<><br/><small>Notes: {a.note.summary}</small></>}</td>
    <td><Pill s={a.status}/></td>
    <td><div className="row" style={{margin:0}}>
     {a.status==='APPROVED'&&a.meetUrl&&<a className="btn sm" href={a.meetUrl} target="_blank" rel="noreferrer"><Video size={14}/> Join Meet</a>}
     {F&&a.status==='PENDING'&&<><button className="btn sm" onClick={()=>approve(a)}>Approve</button><button className="btn sm bad" onClick={()=>act(a,'REJECTED',{message:prompt('Reason (optional)')||undefined})}>Reject</button></>}
     {F&&['PENDING','APPROVED'].includes(a.status)&&<button className="btn sm alt" onClick={()=>act(a,'RESCHEDULE_REQUESTED',{message:prompt('Suggest a new time')||undefined})}>Reschedule</button>}
     {F&&a.status==='APPROVED'&&<><button className="btn sm" onClick={()=>setNote(a)}>Complete</button><button className="btn sm alt" onClick={()=>act(a,'NO_SHOW')}>No-show</button></>}
     {F&&a.status==='RESCHEDULE_REQUESTED'&&<button className="btn sm" onClick={()=>approve(a)}>Approve</button>}
     {S&&a.status==='PENDING'&&<button className="btn sm bad" onClick={()=>act(a,'CANCELLED')}>Cancel</button>}
     {S&&['PENDING','APPROVED'].includes(a.status)&&<button className="btn sm alt" onClick={()=>act(a,'RESCHEDULE_REQUESTED',{message:prompt('Preferred new time')||undefined})}>Reschedule</button>}
     {S&&a.status==='COMPLETED'&&(a.feedback?<small>★ {a.feedback.rating}/5</small>:<button className="btn sm alt" onClick={()=>setFb(a)}>Rate</button>)}
     {(F||user.role==='ADMIN')&&['PENDING','APPROVED'].includes(a.status)&&<button className="btn sm bad" onClick={()=>act(a,'CANCELLED')}>Cancel</button>}
    </div></td></tr>)}</tbody></table></div>}
  {note&&<NoteForm a={note} onDone={()=>{setNote();load()}} act={act}/>}
  {fb&&<FeedbackForm a={fb} onDone={()=>{setFb();load()}}/>}</>}
function NoteForm({a,onDone,act}){const[n,setN]=useState({summary:'',recommendations:'',followUp:''});
 const save=async e=>{e.preventDefault();await api(`/appointments/${a.id}/note`,{method:'POST',body:n});await act(a,'COMPLETED');onDone()};
 return <Modal title="Complete consultation" onClose={onDone}><form onSubmit={save}>{[['summary','Discussion summary'],['recommendations','Recommendations'],['followUp','Follow-up actions']].map(([k,l])=><div key={k}><label htmlFor={k}>{l}</label><textarea id={k} rows={2} required={k==='summary'} value={n[k]} onChange={e=>setN({...n,[k]:e.target.value})}/></div>)}<p><button className="btn">Save and mark completed</button></p></form></Modal>}
function FeedbackForm({a,onDone}){const[r,setR]=useState(5),[c,setC]=useState('');
 return <Modal title="Rate this consultation" onClose={onDone}><form onSubmit={async e=>{e.preventDefault();await api(`/appointments/${a.id}/feedback`,{method:'POST',body:{rating:r,comment:c}});onDone()}}>
  <label htmlFor="r">Rating</label><select id="r" value={r} onChange={e=>setR(+e.target.value)}>{[5,4,3,2,1].map(n=><option key={n} value={n}>{'★'.repeat(n)}</option>)}</select>
  <label htmlFor="c">Comments</label><textarea id="c" rows={3} value={c} onChange={e=>setC(e.target.value)}/><p><button className="btn">Submit feedback</button></p></form></Modal>}

function Availability(){const[d,load]=useLoad('/availability'),[f,setF]=useState({dayOfWeek:1,startTime:'09:00',endTime:'12:00',slotMinutes:30}),[b,setB]=useState(''),[m,setM]=useState();
 const add=async e=>{e.preventDefault();setM();try{await api('/availability',{method:'POST',body:f});load()}catch(e){setM({err:1,text:e.message})}};
 return <><h1>My availability</h1><Msg m={m}/><form className="card row" onSubmit={add}><select aria-label="Day" value={f.dayOfWeek} onChange={e=>setF({...f,dayOfWeek:e.target.value})}>{DAYS.map((x,i)=><option key={i} value={i}>{x}</option>)}</select>
  <input aria-label="Start" type="time" value={f.startTime} onChange={e=>setF({...f,startTime:e.target.value})}/><input aria-label="End" type="time" value={f.endTime} onChange={e=>setF({...f,endTime:e.target.value})}/>
  <select aria-label="Slot length" value={f.slotMinutes} onChange={e=>setF({...f,slotMinutes:e.target.value})}>{[15,20,30,45,60].map(n=><option key={n} value={n}>{n} min</option>)}</select><button className="btn">Add slot</button></form>
  {!d?<Spin/>:<><div className="card"><h3>Weekly schedule</h3>{d.slots.length?d.slots.map(s=><div className="row" key={s.id}><span>{DAYS[s.dayOfWeek]} {s.startTime}–{s.endTime} ({s.slotMinutes} min)</span><button className="btn sm alt" onClick={async()=>{await api('/availability/'+s.id,{method:'DELETE'});load()}}>Remove</button></div>):<div className="empty">Add the days and hours students can book you.</div>}</div>
  <div className="card" style={{marginTop:'1rem'}}><h3>Unavailable dates</h3><div className="row"><input aria-label="Date" type="date" value={b} onChange={e=>setB(e.target.value)}/><button className="btn sm" disabled={!b} onClick={async()=>{await api('/blocked',{method:'POST',body:{date:b}});setB('');load()}}>Block date</button></div>
   {d.blocked.map(x=><div className="row" key={x.id}>{x.date}<button className="btn sm alt" onClick={async()=>{await api('/blocked/'+x.id,{method:'DELETE'});load()}}>Unblock</button></div>)}</div></>}</>}

function Notifications({refresh}){const[l,load]=useLoad('/notifications');useEffect(()=>{api('/notifications/read',{method:'POST'}).then(refresh)},[]);
 return <><h1>Notifications</h1>{!l?<Spin/>:!l.length?<div className="empty">You're all caught up.</div>:l.map(n=><div key={n.id} className={'card '+(n.read?'':'unread')} style={{marginBottom:'.6rem'}}><b>{n.title}</b><br/>{n.body}<br/><small>{fmt(n.createdAt)}</small></div>)}</>}

function AdminUsers(){const[q,setQ]=useState(''),[l,load]=useLoad(`/users?search=${encodeURIComponent(q)}`,[q]),[deps]=useLoad('/departments'),[nu,setNu]=useState(),[m,setM]=useState();
 const patch=async(u,b)=>{try{await api('/users/'+u.id,{method:'PATCH',body:b});load()}catch(e){setM({err:1,text:e.message})}};
 const create=async e=>{e.preventDefault();try{await api('/users',{method:'POST',body:nu});setNu();load()}catch(e){setM({err:1,text:e.message})}};
 return <><h1>Users</h1><Msg m={m}/><div className="row"><input aria-label="Search users" placeholder="Search name or email" value={q} onChange={e=>setQ(e.target.value)}/><button className="btn" onClick={()=>setNu({role:'STUDENT',name:'',email:''})}>Add user</button></div>
  {!l?<Spin/>:<div className="card wrap"><table className="tbl"><thead><tr><th>Name</th><th>Role</th><th>Department</th><th>Status</th><th></th></tr></thead><tbody>{l.map(u=><tr key={u.id}><td>{u.name}<br/><small>{u.email}</small></td>
   <td><select aria-label="Role" value={u.role} onChange={e=>patch(u,{role:e.target.value})}>{['STUDENT','FACULTY','ADMIN'].map(r=><option key={r}>{r}</option>)}</select></td>
   <td><select aria-label="Department" value={u.departmentId||''} onChange={e=>patch(u,{departmentId:e.target.value})}><option value="">—</option>{deps?.map(d=><option key={d.id} value={d.id}>{d.name}</option>)}</select></td>
   <td><Pill s={u.active?'APPROVED':'CANCELLED'}/></td><td><div className="row" style={{margin:0}}><button className="btn sm alt" onClick={()=>patch(u,{active:!u.active})}>{u.active?'Deactivate':'Activate'}</button>
   <button className="btn sm alt" onClick={async()=>{if(confirm('Reset password?')){const r=await api(`/users/${u.id}/reset`,{method:'POST'});alert('Temporary password: '+r.password)}}}>Reset password</button></div></td></tr>)}</tbody></table></div>}
  {nu&&<Modal title="Add user" onClose={()=>setNu()}><form onSubmit={create}>{[['name','Full name'],['email','University email']].map(([k,l])=><div key={k}><label htmlFor={k}>{l}</label><input id={k} required type={k==='email'?'email':'text'} value={nu[k]} onChange={e=>setNu({...nu,[k]:e.target.value})}/></div>)}
   <label htmlFor="ro">Role</label><select id="ro" value={nu.role} onChange={e=>setNu({...nu,role:e.target.value})}>{['STUDENT','FACULTY','ADMIN'].map(r=><option key={r}>{r}</option>)}</select>
   <label htmlFor="dp">Department</label><select id="dp" value={nu.departmentId||''} onChange={e=>setNu({...nu,departmentId:e.target.value})}><option value="">—</option>{deps?.map(d=><option key={d.id} value={d.id}>{d.name}</option>)}</select>
   <label htmlFor="pw">Temporary password</label><input id="pw" placeholder="Default: ChangeMe123!" value={nu.password||''} onChange={e=>setNu({...nu,password:e.target.value})}/><p><button className="btn">Create account</button></p></form></Modal>}</>}

function Departments(){const[l,load]=useLoad('/departments'),[n,setN]=useState(''),[m,setM]=useState();
 const run=async f=>{setM();try{await f();load()}catch(e){setM({err:1,text:e.message})}};
 return <><h1>Departments</h1><Msg m={m}/><form className="row" onSubmit={e=>{e.preventDefault();run(()=>api('/departments',{method:'POST',body:{name:n}}).then(()=>setN('')))}}><input aria-label="New department" placeholder="New department or college" required value={n} onChange={e=>setN(e.target.value)}/><button className="btn">Add</button></form>
  {!l?<Spin/>:l.map(d=><div className="card row" key={d.id} style={{justifyContent:'space-between'}}><span><b>{d.name}</b> · {d._count.users} members</span><span className="row" style={{margin:0}}>
   <button className="btn sm alt" onClick={()=>{const x=prompt('Rename',d.name);x&&run(()=>api('/departments/'+d.id,{method:'PATCH',body:{name:x}}))}}>Rename</button>
   <button className="btn sm bad" onClick={()=>confirm('Delete department?')&&run(()=>api('/departments/'+d.id,{method:'DELETE'}))}>Delete</button></span></div>)}</>}

function Profile({user,setUser}){const[f,setF]=useState(user),[pw,setPw]=useState({current:'',next:''}),[m,setM]=useState();
 const save=async e=>{e.preventDefault();try{setUser(await api('/me',{method:'PATCH',body:{name:f.name,avatarUrl:f.avatarUrl,bio:f.bio,specialization:f.specialization,office:f.office}}));setM({text:'Profile saved'})}catch(e){setM({err:1,text:e.message})}};
 const chg=async e=>{e.preventDefault();try{await api('/me/password',{method:'POST',body:pw});setPw({current:'',next:''});setM({text:'Password changed'})}catch(e){setM({err:1,text:e.message})}};
 const K=[['name','Full name'],['avatarUrl','Profile picture URL'],...(user.role==='FACULTY'?[['specialization','Specialization'],['office','Office location'],['bio','Biography']]:[])];
 return <><h1>Profile</h1><Msg m={m}/><form className="card" onSubmit={save}>{K.map(([k,l])=><div key={k}><label htmlFor={k}>{l}</label><input id={k} value={f[k]||''} onChange={e=>setF({...f,[k]:e.target.value})}/></div>)}<p><button className="btn">Save profile</button></p></form>
  <form className="card" style={{marginTop:'1rem'}} onSubmit={chg}><h3>Change password</h3><label htmlFor="cp">Current password</label><input id="cp" type="password" required value={pw.current} onChange={e=>setPw({...pw,current:e.target.value})}/><label htmlFor="np">New password (8+ characters)</label><input id="np" type="password" minLength={8} required value={pw.next} onChange={e=>setPw({...pw,next:e.target.value})}/><p><button className="btn">Change password</button></p></form></>}

export default function App(){const[user,setUser]=useState(),[ready,setReady]=useState(false),[page,setPage]=useState('dashboard'),[open,setOpen]=useState(false),[unread,setUnread]=useState(0),[logoutOpen,setLogoutOpen]=useState(false);
 useEffect(()=>{localStorage.getItem('t')?api('/me').then(setUser).catch(()=>localStorage.removeItem('t')).finally(()=>setReady(true)):setReady(true)},[]);
 const refresh=useCallback(()=>api('/stats').then(s=>setUnread(s.unread)).catch(()=>{}),[]);useEffect(()=>{user&&refresh()},[user,page]);
 if(!ready)return <Spin/>;if(!user)return <Login onLogin={setUser}/>;
 const logout=()=>{localStorage.removeItem('t');setLogoutOpen(false);setUser(null);setPage('dashboard')};
 const R=user.role,nav=[['dashboard','Dashboard',LayoutDashboard],...(R==='STUDENT'?[['faculty','Faculty directory',UserSearch]]:[]),['appts',R==='ADMIN'?'Consultations':'Appointments',CalendarCheck],
  ...(R==='FACULTY'?[['avail','Availability',Clock]]:[]),...(R==='ADMIN'?[['users','Users',Users],['depts','Departments',Building2]]:[]),['profile','Profile',Users]];
 const go=p=>{setPage(p);setOpen(false)};
 const view={dashboard:<Dashboard user={user} go={go}/>,faculty:<Directory user={user}/>,appts:<Appointments user={user}/>,avail:<Availability/>,users:<AdminUsers/>,depts:<Departments/>,notes:<Notifications refresh={refresh}/>,profile:<Profile user={user} setUser={setUser}/>}[page];
 return <div className="shell">
  <nav className={'side'+(open?' open':'')} aria-label="Main">
   <div className="brand"><span className="brand-mark">W</span><span><b>WMSU</b><small>FACULTY CONSULTATION</small></span></div>
   <span className="nav-caption">WORKSPACE</span>
   {nav.map(([k,l,I])=><button key={k} className={'nav'+(page===k?' on':'')} aria-current={page===k} onClick={()=>go(k)}><I size={18}/><span>{l}</span></button>)}
   <div className="side-bottom"><span>Connect. Consult. Achieve.</span><button className="nav signout" onClick={()=>setLogoutOpen(true)}><LogOut size={18}/><span>Sign out</span></button></div>
  </nav>
  <div className="app-content">
   <header className="topbar"><div className="topbar-left"><button className="mobile-menu" aria-label="Menu" onClick={()=>setOpen(!open)}><Menu/></button><button className="header-search" onClick={()=>go(R==='STUDENT'?'faculty':'appts')}><Search size={17}/><span>{R==='STUDENT'?'Search faculty...':'Search consultations...'}</span></button></div>
    <div className="topbar-actions"><button className="notification-button" aria-label={`Notifications${unread?`, ${unread} unread`:''}`} onClick={()=>go('notes')}><Bell size={19}/>{unread>0&&<span className="notification-dot">{unread}</span>}</button><span className="topbar-divider"/><div className="topbar-profile"><Avatar u={user}/><span><b>{user.name}</b><small>{R.toLowerCase()}</small></span></div></div>
   </header>
   <main className="main">{view}</main>
  </div>
  {logoutOpen&&<Modal title="Log out?" onClose={()=>setLogoutOpen(false)}><p>Are you sure you want to log out of your account?</p><div className="dialog-actions"><button type="button" className="btn alt" onClick={()=>setLogoutOpen(false)}>Cancel</button><button type="button" className="btn" onClick={logout}>Log out</button></div></Modal>}
 </div>}
