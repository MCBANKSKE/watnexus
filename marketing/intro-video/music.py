import numpy as np, wave, sys
S=sys.argv[1]
SR=44100; DUR=66.0; N=int(SR*DUR)
out=np.zeros((N,2))
BPM=104; beat=60/BPM; bar=beat*4
REVEAL=24.0
def note(m): return 440*2**((m-69)/12)
def env(n,a,r):
    e=np.ones(n); a=int(a*SR); r=int(r*SR)
    if a: e[:a]=np.linspace(0,1,a)
    if r: e[-r:]*=np.linspace(1,0,r)
    return e
def add(sig,start,gain=1.0,pan=0.0):
    i=int(start*SR)
    if i>=N or i<0: return
    j=min(N,i+len(sig)); s=sig[:j-i]*gain
    out[i:j,0]+=s*(1-pan); out[i:j,1]+=s*(1+pan)
def pad(freqs,dur):
    n=int(dur*SR); tt=np.arange(n)/SR; s=np.zeros(n)
    for f in freqs:
        for k,a in [(1,1),(2,.35),(3,.15)]:
            for d in (-0.12,0.12):
                s+=a*np.sin(2*np.pi*(f*k+d*k)*tt+np.random.rand()*6)
    return s/len(freqs)*env(n,dur*0.35,dur*0.4)
def pluck(f,dur=0.5):
    n=int(dur*SR); tt=np.arange(n)/SR
    s=(np.sin(2*np.pi*f*tt)+.3*np.sin(2*np.pi*2*f*tt)+.1*np.sin(2*np.pi*3*f*tt))*np.exp(-tt*7)
    return s*env(n,0.004,0.05)
def kick():
    n=int(0.35*SR); tt=np.arange(n)/SR
    f=50+90*np.exp(-tt*30); ph=2*np.pi*np.cumsum(f)/SR
    return np.sin(ph)*np.exp(-tt*9)
def hat():
    n=int(0.06*SR); s=np.diff(np.concatenate([[0],np.random.randn(n)]))
    return s*np.exp(-np.arange(n)/SR*70)*0.5
def clap():
    n=int(0.2*SR); s=np.random.randn(n)*np.exp(-np.arange(n)/SR*25)
    return np.convolve(s,np.ones(8)/8,'same')
np.random.seed(3)
prob=[[57,60,64],[53,57,60],[50,53,57],[52,56,59]]
sol=[[60,64,67],[55,59,62],[57,60,64],[53,57,60]]
tpos=0.0; i=0
while tpos<REVEAL-0.01:
    ch=prob[i%4]; d=min(bar*2,REVEAL-tpos)
    add(pad([note(m) for m in ch],d+0.8),tpos,0.16)
    add(pad([note(ch[0]-12)],d+0.8),tpos,0.10)
    for b in range(int(d/beat)):
        add(pluck(note(ch[0]+24),0.12),tpos+b*beat,0.05,0.3 if b%2 else -0.3)
    tpos+=bar*2; i+=1
n=int(2.0*SR); tt=np.arange(n)/SR; r=np.random.randn(n)*(tt/2.0)**2
r=np.convolve(r,np.ones(30)/30,'same'); add(r,REVEAL-2.0,0.25)
add(kick(),REVEAL,0.9)
tpos=REVEAL; i=0
arp=[0,4,7,12,7,4,0,7]
while tpos<DUR:
    ch=sol[i%4]
    add(pad([note(m) for m in ch],bar+0.6),tpos,0.13)
    add(pad([note(ch[0]-12)],bar+0.6),tpos,0.12)
    for k in range(8):
        add(pluck(note(ch[0]+12+arp[k]),0.35),tpos+k*beat/2,0.07,(-0.4 if k%2 else 0.4))
    if tpos < DUR-2.5:
        for b in range(4):
            add(kick(),tpos+b*beat,0.55)
            add(hat(),tpos+b*beat+beat/2,0.12)
            if b in (1,3): add(clap(),tpos+b*beat,0.10)
    tpos+=bar; i+=1
fade=np.ones(N); fade[:int(0.3*SR)]=np.linspace(0,1,int(0.3*SR)); fade[-int(2.5*SR):]=np.linspace(1,0,int(2.5*SR))
out*=fade[:,None]
out=np.tanh(out*1.4); out/=np.max(np.abs(out))/0.7
w=wave.open(S+'/music.wav','wb'); w.setnchannels(2); w.setsampwidth(2); w.setframerate(SR)
w.writeframes((out*32767).astype(np.int16).tobytes()); w.close()
print('ok')
