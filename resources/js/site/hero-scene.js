import * as THREE from 'three';
import { RoundedBoxGeometry } from 'three/examples/jsm/geometries/RoundedBoxGeometry.js';

/**
 * Hero 3D scene: a phone showing a live WhatsApp conversation, orbited by
 * a "nexus" of connected businesses with messages travelling along the links.
 */
export function mountHeroScene(canvas) {
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    let renderer;
    try {
        renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true });
    } catch (e) {
        canvas.closest('[data-hero-3d]')?.classList.add('no-webgl');
        return () => {};
    }

    renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
    renderer.outputColorSpace = THREE.SRGBColorSpace;

    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(38, 1, 0.1, 100);
    camera.position.set(0, 0.2, 9.5);

    // Lights
    scene.add(new THREE.AmbientLight(0xffffff, 0.7));
    const key = new THREE.DirectionalLight(0xffffff, 1.6);
    key.position.set(4, 6, 6);
    scene.add(key);
    const rim = new THREE.PointLight(0x25d366, 30, 20);
    rim.position.set(-4, -1, 3);
    scene.add(rim);
    const blue = new THREE.PointLight(0x2f6bff, 24, 20);
    blue.position.set(4, -3, -2);
    scene.add(blue);

    const root = new THREE.Group();
    scene.add(root);

    // ---------- Phone ----------
    const phone = new THREE.Group();
    phone.scale.setScalar(1.12);
    root.add(phone);

    const body = new THREE.Mesh(
        new RoundedBoxGeometry(2.3, 4.6, 0.26, 8, 0.32),
        new THREE.MeshStandardMaterial({ color: 0x0f1a24, metalness: 0.65, roughness: 0.28 })
    );
    phone.add(body);

    const screenCanvas = document.createElement('canvas');
    screenCanvas.width = 540;
    screenCanvas.height = 1080;
    const screenTexture = new THREE.CanvasTexture(screenCanvas);
    screenTexture.colorSpace = THREE.SRGBColorSpace;
    screenTexture.anisotropy = 4;

    const screen = new THREE.Mesh(
        new THREE.PlaneGeometry(2.08, 4.16),
        new THREE.MeshBasicMaterial({ map: screenTexture, toneMapped: false })
    );
    screen.position.z = 0.135;
    phone.add(screen);

    // ---------- Nexus network ----------
    const network = new THREE.Group();
    root.add(network);

    const nodeMaterial = new THREE.MeshStandardMaterial({
        color: 0x25d366, emissive: 0x0c7a3e, emissiveIntensity: 0.9, metalness: 0.2, roughness: 0.4,
    });
    const blueNodeMaterial = new THREE.MeshStandardMaterial({
        color: 0x3b82f6, emissive: 0x1d3f9c, emissiveIntensity: 0.9, metalness: 0.2, roughness: 0.4,
    });

    const nodes = [];
    const NODE_COUNT = 14;
    for (let i = 0; i < NODE_COUNT; i++) {
        const phi = Math.acos(1 - (2 * (i + 0.5)) / NODE_COUNT);
        const theta = Math.PI * (1 + Math.sqrt(5)) * i;
        const radius = 3.6 + (i % 3) * 0.45;
        const position = new THREE.Vector3(
            radius * Math.sin(phi) * Math.cos(theta),
            radius * Math.cos(phi) * 0.8,
            radius * Math.sin(phi) * Math.sin(theta) - 0.6
        );
        const node = new THREE.Mesh(
            new THREE.IcosahedronGeometry(i % 4 === 0 ? 0.2 : 0.12, 1),
            i % 3 === 0 ? blueNodeMaterial : nodeMaterial
        );
        node.position.copy(position);
        network.add(node);
        nodes.push(node);
    }

    // Links from each node to the phone.
    const linkMaterial = new THREE.LineBasicMaterial({ color: 0x5fe39a, transparent: true, opacity: 0.22 });
    const curves = nodes.map((node) => {
        const start = node.position.clone();
        // Links end behind the phone so messages appear to flow into it.
        const end = new THREE.Vector3(0, 0, -0.45);
        const mid = start.clone().multiplyScalar(0.5).add(new THREE.Vector3(0, 0.6, -0.9));
        const curve = new THREE.QuadraticBezierCurve3(start, mid, end);
        const line = new THREE.Line(new THREE.BufferGeometry().setFromPoints(curve.getPoints(40)), linkMaterial);
        network.add(line);
        return curve;
    });

    // Message pulses travelling along links.
    const pulseGeometry = new THREE.SphereGeometry(0.06, 12, 12);
    const pulseMaterial = new THREE.MeshBasicMaterial({ color: 0xb9ffd6 });
    const pulses = curves.map((curve, i) => {
        const mesh = new THREE.Mesh(pulseGeometry, pulseMaterial);
        network.add(mesh);
        return { mesh, curve, t: (i * 0.137) % 1, speed: 0.12 + (i % 5) * 0.03, inbound: i % 2 === 0 };
    });

    // Orbit ring
    const ring = new THREE.Mesh(
        new THREE.TorusGeometry(3.1, 0.008, 8, 160),
        new THREE.MeshBasicMaterial({ color: 0x25d366, transparent: true, opacity: 0.35 })
    );
    ring.rotation.x = Math.PI / 2.4;
    root.add(ring);

    // Dust particles
    const dustGeometry = new THREE.BufferGeometry();
    const dustCount = 400;
    const dustPositions = new Float32Array(dustCount * 3);
    for (let i = 0; i < dustCount; i++) {
        dustPositions[i * 3] = (Math.random() - 0.5) * 18;
        dustPositions[i * 3 + 1] = (Math.random() - 0.5) * 12;
        dustPositions[i * 3 + 2] = (Math.random() - 0.5) * 10 - 2;
    }
    dustGeometry.setAttribute('position', new THREE.BufferAttribute(dustPositions, 3));
    const dust = new THREE.Points(
        dustGeometry,
        new THREE.PointsMaterial({ color: 0x9ae6b4, size: 0.03, transparent: true, opacity: 0.6 })
    );
    scene.add(dust);

    // ---------- Chat screen animation ----------
    const conversation = [
        { from: 'them', text: 'Hi Jane 👋 Your order #A-1001 has shipped!' },
        { from: 'me', text: 'Amazing, when will it arrive?' },
        { from: 'them', text: 'Tomorrow before 5pm. Track: watnex.us/t/A1001' },
        { from: 'them', text: '482913 is your verification code.', otp: true },
        { from: 'them', text: '🎉 Black Friday: 20% off with code BF20' },
        { from: 'me', text: 'Yes please!' },
    ];
    let visibleMessages = 1;
    let lastMessageAt = 0;

    function wrap(ctx, text, maxWidth) {
        const words = text.split(' ');
        const lines = [];
        let line = '';
        words.forEach((word) => {
            const test = line ? `${line} ${word}` : word;
            if (ctx.measureText(test).width > maxWidth && line) {
                lines.push(line);
                line = word;
            } else {
                line = test;
            }
        });
        lines.push(line);
        return lines;
    }

    function roundRect(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }

    function drawScreen() {
        const ctx = screenCanvas.getContext('2d');
        const W = screenCanvas.width;
        const H = screenCanvas.height;

        ctx.fillStyle = '#0b141a';
        ctx.fillRect(0, 0, W, H);

        // Header
        ctx.fillStyle = '#1f2c34';
        ctx.fillRect(0, 0, W, 150);
        ctx.fillStyle = '#25d366';
        ctx.beginPath();
        ctx.arc(70, 95, 34, 0, Math.PI * 2);
        ctx.fill();
        ctx.fillStyle = '#0b141a';
        ctx.font = 'bold 34px Inter, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText('A', 70, 107);
        ctx.textAlign = 'left';
        ctx.fillStyle = '#e9edef';
        ctx.font = '600 32px Inter, sans-serif';
        ctx.fillText('Acme Store', 122, 90);
        ctx.fillStyle = '#25d366';
        ctx.font = '24px Inter, sans-serif';
        ctx.fillText('✔ Business account', 122, 124);

        // Messages (bottom aligned)
        ctx.font = '27px Inter, sans-serif';
        const maxBubble = W * 0.68;
        const bubbles = conversation.slice(0, visibleMessages).map((m) => {
            const lines = wrap(ctx, m.text, maxBubble - 44);
            const height = lines.length * 36 + 40;
            return { ...m, lines, height };
        });

        let y = H - 60;
        for (let i = bubbles.length - 1; i >= 0 && y > 170; i--) {
            const b = bubbles[i];
            const width = Math.min(maxBubble, Math.max(...b.lines.map((l) => ctx.measureText(l).width)) + 44);
            y -= b.height;
            const x = b.from === 'me' ? W - width - 28 : 28;
            ctx.fillStyle = b.from === 'me' ? '#005c4b' : '#1f2c34';
            roundRect(ctx, x, y, width, b.height - 14, 20);
            ctx.fill();
            ctx.fillStyle = b.otp ? '#7cf2a9' : '#e9edef';
            ctx.font = b.otp ? 'bold 27px Inter, sans-serif' : '27px Inter, sans-serif';
            b.lines.forEach((line, li) => ctx.fillText(line, x + 22, y + 42 + li * 36));
            ctx.font = '27px Inter, sans-serif';
            y -= 6;
        }

        // Input bar
        ctx.fillStyle = '#1f2c34';
        roundRect(ctx, 20, H - 46, W - 40, 34, 17);
        ctx.fill();

        screenTexture.needsUpdate = true;
    }

    drawScreen();

    // ---------- Interaction ----------
    const pointer = { x: 0, y: 0 };
    const onPointerMove = (event) => {
        pointer.x = (event.clientX / window.innerWidth) * 2 - 1;
        pointer.y = (event.clientY / window.innerHeight) * 2 - 1;
    };
    window.addEventListener('pointermove', onPointerMove, { passive: true });

    function resize() {
        const { clientWidth, clientHeight } = canvas;
        if (!clientWidth || !clientHeight) return;
        renderer.setSize(clientWidth, clientHeight, false);
        camera.aspect = clientWidth / clientHeight;
        // Pull the camera back on narrow screens so everything fits.
        camera.position.z = camera.aspect < 0.8 ? 13 : 9.5;
        camera.updateProjectionMatrix();
    }
    const resizeObserver = new ResizeObserver(resize);
    resizeObserver.observe(canvas);
    resize();

    let visible = true;
    const intersection = new IntersectionObserver(([entry]) => { visible = entry.isIntersecting; });
    intersection.observe(canvas);

    const clock = new THREE.Clock();
    let frame;

    function render() {
        frame = requestAnimationFrame(render);
        if (!visible || document.hidden) return;

        const delta = Math.min(clock.getDelta(), 0.05);
        const elapsed = clock.elapsedTime;

        // Phone float + follow pointer
        phone.rotation.y += ((-0.35 + pointer.x * 0.35) - phone.rotation.y) * 0.05;
        phone.rotation.x += ((pointer.y * 0.18) - phone.rotation.x) * 0.05;
        phone.position.y = Math.sin(elapsed * 1.2) * 0.08;

        network.rotation.y = elapsed * 0.08;
        ring.rotation.z = elapsed * 0.15;
        dust.rotation.y = elapsed * 0.01;

        pulses.forEach((p) => {
            p.t = (p.t + p.speed * delta) % 1;
            p.mesh.position.copy(p.curve.getPoint(p.inbound ? p.t : 1 - p.t));
            p.mesh.scale.setScalar(0.6 + Math.sin(p.t * Math.PI) * 0.8);
        });

        // Reveal chat messages one by one, then loop.
        if (elapsed - lastMessageAt > 1.8) {
            lastMessageAt = elapsed;
            visibleMessages = visibleMessages >= conversation.length ? 1 : visibleMessages + 1;
            drawScreen();
        }

        renderer.render(scene, camera);
    }

    if (reduceMotion) {
        visibleMessages = conversation.length;
        drawScreen();
        phone.rotation.y = -0.35;
        renderer.render(scene, camera);
    } else {
        render();
    }

    return () => {
        cancelAnimationFrame(frame);
        resizeObserver.disconnect();
        intersection.disconnect();
        window.removeEventListener('pointermove', onPointerMove);
        renderer.dispose();
    };
}
