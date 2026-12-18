<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import * as THREE from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import {
    Box,
    Grid3x3,
    Pause,
    Play,
    RotateCcw,
    Sun,
    ZoomIn,
    ZoomOut,
} from 'lucide-vue-next';

const props = withDefaults(
    defineProps<{
        modelUrl?: string | null;
        posterUrl?: string | null;
        title: string;
        autoRotate?: boolean;
        heightClass?: string;
    }>(),
    {
        modelUrl: null,
        posterUrl: null,
        autoRotate: true,
        heightClass: 'h-72 sm:h-80',
    }
);

const { t } = useI18n();

const stageRef = ref<HTMLElement | null>(null);
const loading = ref(true);
const webglSupported = ref(true);
const isAutoRotating = ref(props.autoRotate);
const wireframe = ref(false);
const lightingPreset = ref<'studio' | 'warm' | 'evening'>('warm');
const activeModelKind = ref<'glb' | 'sculpted'>('sculpted');

let scene: THREE.Scene | null = null;
let camera: THREE.PerspectiveCamera | null = null;
let renderer: THREE.WebGLRenderer | null = null;
let controls: OrbitControls | null = null;
let modelGroup: THREE.Group | null = null;
let ambientLight: THREE.AmbientLight | null = null;
let keyLight: THREE.DirectionalLight | null = null;
let rimLight: THREE.DirectionalLight | null = null;
let resizeObserver: ResizeObserver | null = null;
let rafId: number | null = null;
let disposed = false;

function resolveSafeUrl(url: string | null | undefined): string | null {
    if (!url || typeof url !== 'string') return null;
    const trimmed = url.trim();
    if (!trimmed || trimmed.includes('..') || /^(javascript|data):/i.test(trimmed)) return null;
    if (trimmed.startsWith('http://') || trimmed.startsWith('https://') || trimmed.startsWith('/')) return trimmed;
    return `/storage/${trimmed.replace(/^\/+/, '')}`;
}

function supportsWebGL(): boolean {
    if (typeof window === 'undefined' || typeof document === 'undefined') return false;
    try {
        const canvas = document.createElement('canvas');
        return Boolean(
            window.WebGLRenderingContext &&
                (canvas.getContext('webgl2') || canvas.getContext('webgl') || canvas.getContext('experimental-webgl'))
        );
    } catch {
        return false;
    }
}

function clearModelGroup(): void {
    if (!modelGroup || !scene) return;
    scene.remove(modelGroup);
    modelGroup.traverse((obj: any) => {
        if (obj.geometry) obj.geometry.dispose?.();
        if (obj.material) {
            const mats = Array.isArray(obj.material) ? obj.material : [obj.material];
            for (const mat of mats) {
                mat.map?.dispose?.();
                mat.dispose?.();
            }
        }
    });
    modelGroup = null;
}

function centerAndFitGroup(group: THREE.Group): void {
    const box = new THREE.Box3().setFromObject(group);
    const size = box.getSize(new THREE.Vector3());
    const center = box.getCenter(new THREE.Vector3());
    const maxDim = Math.max(size.x, size.y, size.z, 0.01);
    const normScale = 2.0 / maxDim;
    group.scale.multiplyScalar(normScale);
    group.position.set(-center.x * normScale, -center.y * normScale + 0.05, -center.z * normScale);
}

function applyWireframeFlag(): void {
    if (!modelGroup) return;
    modelGroup.traverse((obj: any) => {
        if (obj.isMesh && obj.material) {
            const mats = Array.isArray(obj.material) ? obj.material : [obj.material];
            for (const m of mats) {
                m.wireframe = wireframe.value;
            }
        }
    });
}

function buildProceduralDish(texUrl: string | null): THREE.Group {
    const grp = new THREE.Group();

    const plateMat = new THREE.MeshStandardMaterial({
        color: 0xf6f3ee,
        roughness: 0.24,
        metalness: 0.08,
    });

    const pts = [
        new THREE.Vector2(0, -0.02),
        new THREE.Vector2(0.58, -0.02),
        new THREE.Vector2(0.62, 0.0),
        new THREE.Vector2(0.95, 0.09),
        new THREE.Vector2(1.0, 0.13),
        new THREE.Vector2(0.94, 0.135),
        new THREE.Vector2(0.80, 0.055),
        new THREE.Vector2(0, 0.025),
    ];
    const plateGeo = new THREE.LatheGeometry(pts, 48);
    const plateMesh = new THREE.Mesh(plateGeo, plateMat);
    plateMesh.receiveShadow = true;
    plateMesh.castShadow = true;
    grp.add(plateMesh);

    const foodGeo = new THREE.CylinderGeometry(0.76, 0.78, 0.06, 48, 4);
    const foodMat = new THREE.MeshStandardMaterial({
        color: 0xffffff,
        roughness: 0.55,
        metalness: 0.05,
    });

    if (texUrl) {
        const texLoader = new THREE.TextureLoader();
        texLoader.load(texUrl, (tex) => {
            if (disposed) {
                tex.dispose();
                return;
            }
            tex.colorSpace = THREE.SRGBColorSpace;
            foodMat.map = tex;
            foodMat.needsUpdate = true;
        });
    } else {
        foodMat.color.setHex(0xd97706);
    }

    const foodMesh = new THREE.Mesh(foodGeo, foodMat);
    foodMesh.position.y = 0.065;
    foodMesh.castShadow = true;
    grp.add(foodMesh);

    return grp;
}

function loadDishAsset(): void {
    if (!scene) return;
    loading.value = true;
    clearModelGroup();

    const safeGlb = resolveSafeUrl(props.modelUrl);
    const safePoster = resolveSafeUrl(props.posterUrl);

    if (safeGlb && /\.(glb|gltf)(\?.*)?$/i.test(safeGlb)) {
        const loader = new GLTFLoader();
        loader.load(
            safeGlb,
            (gltf) => {
                if (disposed || !scene) return;
                clearModelGroup();
                const root = gltf.scene || new THREE.Group();
                root.traverse((obj: any) => {
                    if (obj.isMesh) {
                        obj.castShadow = true;
                        obj.receiveShadow = true;
                    }
                });
                centerAndFitGroup(root);
                modelGroup = root;
                scene.add(root);
                activeModelKind.value = 'glb';
                applyWireframeFlag();
                loading.value = false;
            },
            undefined,
            () => {
                if (disposed || !scene) return;
                const fallback = buildProceduralDish(safePoster);
                centerAndFitGroup(fallback);
                modelGroup = fallback;
                scene.add(fallback);
                activeModelKind.value = 'sculpted';
                applyWireframeFlag();
                loading.value = false;
            }
        );
    } else {
        const fallback = buildProceduralDish(safePoster);
        centerAndFitGroup(fallback);
        modelGroup = fallback;
        scene.add(fallback);
        activeModelKind.value = 'sculpted';
        applyWireframeFlag();
        loading.value = false;
    }
}

function applyLighting(): void {
    if (!scene || !ambientLight || !keyLight || !rimLight) return;
    if (lightingPreset.value === 'studio') {
        scene.background = new THREE.Color(0xf1f5f9);
        ambientLight.intensity = 1.25;
        keyLight.color.setHex(0xffffff);
        keyLight.intensity = 2.1;
        rimLight.color.setHex(0x93c5fd);
        rimLight.intensity = 1.1;
    } else if (lightingPreset.value === 'evening') {
        scene.background = new THREE.Color(0x0b1120);
        ambientLight.intensity = 0.7;
        keyLight.color.setHex(0xffd6a5);
        keyLight.intensity = 2.2;
        rimLight.color.setHex(0x2dd4bf);
        rimLight.intensity = 1.45;
    } else {
        scene.background = new THREE.Color(0x181b24);
        ambientLight.intensity = 0.95;
        keyLight.color.setHex(0xfff1dc);
        keyLight.intensity = 2.0;
        rimLight.color.setHex(0xfbbf24);
        rimLight.intensity = 0.95;
    }
}

function resetCamera(): void {
    if (!camera || !controls) return;
    camera.position.set(0.0, 1.45, 2.35);
    controls.target.set(0, 0.05, 0);
    controls.update();
}

function adjustZoom(factor: number): void {
    if (!camera || !controls) return;
    const offset = camera.position.clone().sub(controls.target);
    const len = THREE.MathUtils.clamp(offset.length() * factor, 1.25, 5.2);
    offset.setLength(len);
    camera.position.copy(controls.target).add(offset);
    controls.update();
}

function cycleLighting(): void {
    const order: Array<'warm' | 'studio' | 'evening'> = ['warm', 'studio', 'evening'];
    const idx = order.indexOf(lightingPreset.value);
    lightingPreset.value = order[(idx + 1) % order.length];
    applyLighting();
}

function toggleWireframe(): void {
    wireframe.value = !wireframe.value;
    applyWireframeFlag();
}

function toggleAutoRotate(): void {
    isAutoRotating.value = !isAutoRotating.value;
    if (controls) {
        controls.autoRotate = isAutoRotating.value;
    }
}

onMounted(() => {
    disposed = false;
    if (!supportsWebGL() || !stageRef.value) {
        webglSupported.value = false;
        loading.value = false;
        return;
    }

    const host = stageRef.value;
    const width = Math.max(320, host.clientWidth || 480);
    const height = Math.max(240, host.clientHeight || 300);

    try {
        scene = new THREE.Scene();
        camera = new THREE.PerspectiveCamera(40, width / height, 0.1, 50);
        camera.position.set(0.0, 1.45, 2.35);

        renderer = new THREE.WebGLRenderer({ antialias: true, alpha: false, powerPreference: 'high-performance' });
        renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
        renderer.setSize(width, height);
        renderer.shadowMap.enabled = true;
        renderer.shadowMap.type = THREE.PCFSoftShadowMap;
        renderer.toneMapping = THREE.ACESFilmicToneMapping;
        renderer.toneMappingExposure = 1.08;
        host.innerHTML = '';
        host.appendChild(renderer.domElement);

        controls = new OrbitControls(camera, renderer.domElement);
        controls.enableDamping = true;
        controls.dampingFactor = 0.06;
        controls.enablePan = false;
        controls.minDistance = 1.25;
        controls.maxDistance = 5.2;
        controls.maxPolarAngle = Math.PI * 0.48;
        controls.minPolarAngle = 0.18;
        controls.autoRotate = isAutoRotating.value;
        controls.autoRotateSpeed = 1.45;
        controls.target.set(0, 0.05, 0);

        ambientLight = new THREE.AmbientLight(0xffffff, 0.95);
        scene.add(ambientLight);

        keyLight = new THREE.DirectionalLight(0xfff1dc, 2.0);
        keyLight.position.set(2.5, 4.2, 2.8);
        keyLight.castShadow = true;
        keyLight.shadow.mapSize.width = 1024;
        keyLight.shadow.mapSize.height = 1024;
        scene.add(keyLight);

        rimLight = new THREE.DirectionalLight(0xfbbf24, 0.95);
        rimLight.position.set(-3.0, 2.0, -2.6);
        scene.add(rimLight);

        const pedestalGeo = new THREE.CircleGeometry(1.5, 48);
        const pedestalMat = new THREE.ShadowMaterial({ opacity: 0.25 });
        const shadowPlane = new THREE.Mesh(pedestalGeo, pedestalMat);
        shadowPlane.rotation.x = -Math.PI / 2;
        shadowPlane.position.y = -0.14;
        shadowPlane.receiveShadow = true;
        scene.add(shadowPlane);

        applyLighting();
        loadDishAsset();

        if (typeof ResizeObserver !== 'undefined') {
            resizeObserver = new ResizeObserver((entries) => {
                for (const entry of entries) {
                    const w = Math.max(200, entry.contentRect.width);
                    const h = Math.max(180, entry.contentRect.height);
                    if (camera && renderer) {
                        camera.aspect = w / h;
                        camera.updateProjectionMatrix();
                        renderer.setSize(w, h);
                    }
                }
            });
            resizeObserver.observe(host);
        }

        const tick = () => {
            if (disposed) return;
            rafId = window.requestAnimationFrame(tick);
            controls?.update();
            if (scene && camera && renderer) {
                renderer.render(scene, camera);
            }
        };
        tick();
    } catch {
        webglSupported.value = false;
        loading.value = false;
    }
});

watch(
    () => [props.modelUrl, props.posterUrl],
    () => {
        if (scene) loadDishAsset();
    }
);

onBeforeUnmount(() => {
    disposed = true;
    if (rafId !== null) window.cancelAnimationFrame(rafId);
    resizeObserver?.disconnect();
    controls?.dispose();
    clearModelGroup();
    renderer?.dispose();
    scene = null;
    camera = null;
    renderer = null;
    controls = null;
});
</script>

<template>
    <div
        data-dish-3d-viewer
        class="relative overflow-hidden rounded-2xl border border-slate-700/60 bg-[#181B24] shadow-lg"
    >
        <!-- Top Status Pills -->
        <div class="pointer-events-none absolute inset-x-3 top-3 z-10 flex items-center justify-between gap-2">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-950/75 px-3 py-1 text-[11px] font-bold text-teal-300 backdrop-blur-md">
                <Box class="h-3.5 w-3.5" />
                <span>{{ activeModelKind === 'glb' ? t('dish3d.glb_loaded') : t('dish3d.fallback_active') }}</span>
            </span>

            <span class="hidden rounded-full bg-slate-950/65 px-2.5 py-1 text-[10px] font-medium text-slate-200 backdrop-blur-md sm:inline-block">
                {{ t('dish3d.drag_hint') }}
            </span>
        </div>

        <!-- 3D WebGL Canvas Stage -->
        <div
            ref="stageRef"
            :class="heightClass"
            class="w-full cursor-grab active:cursor-grabbing"
            :aria-label="title"
        >
            <!-- Accessible non-WebGL / SSR preview -->
            <div v-if="!webglSupported" class="relative flex h-full w-full items-center justify-center bg-slate-900">
                <img
                    v-if="posterUrl"
                    :src="resolveSafeUrl(posterUrl) || ''"
                    :alt="title"
                    class="h-full w-full object-cover opacity-80"
                />
                <div class="absolute inset-0 flex flex-col items-center justify-center bg-slate-950/45 p-4 text-center text-white">
                    <Box class="h-8 w-8 text-teal-400" />
                    <p class="mt-2 text-xs font-bold">{{ t('dish3d.fallback_active') }}</p>
                </div>
            </div>
        </div>

        <!-- Loading Overlay -->
        <div
            v-if="loading"
            class="absolute inset-0 z-20 flex flex-col items-center justify-center gap-2 bg-slate-950/75 text-xs font-semibold text-white backdrop-blur-xs"
        >
            <Box class="h-6 w-6 animate-spin text-teal-400" />
            <span>{{ t('dish3d.loading') }}</span>
        </div>

        <!-- Interactive 3D Viewport Controls -->
        <div class="flex flex-wrap items-center justify-between gap-1.5 border-t border-white/10 bg-slate-950/90 px-3 py-2 text-[11px] text-slate-200">
            <div class="flex flex-wrap items-center gap-1.5">
                <button
                    type="button"
                    data-3d-rotate-btn
                    class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 font-semibold transition"
                    :class="isAutoRotating ? 'bg-(--ros-primary) text-white' : 'bg-white/10 hover:bg-white/15'"
                    @click="toggleAutoRotate"
                >
                    <Pause v-if="isAutoRotating" class="h-3 w-3" />
                    <Play v-else class="h-3 w-3" />
                    <span>{{ t('dish3d.auto_rotate') }}</span>
                </button>

                <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-lg bg-white/10 px-2.5 py-1 font-semibold transition hover:bg-white/15"
                    @click="cycleLighting"
                >
                    <Sun class="h-3 w-3 text-amber-300" />
                    <span>
                        {{
                            lightingPreset === 'studio'
                                ? t('dish3d.lighting_studio')
                                : lightingPreset === 'evening'
                                  ? t('dish3d.lighting_evening')
                                  : t('dish3d.lighting_warm')
                        }}
                    </span>
                </button>

                <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 font-semibold transition"
                    :class="wireframe ? 'bg-teal-600 text-white' : 'bg-white/10 hover:bg-white/15'"
                    @click="toggleWireframe"
                >
                    <Grid3x3 class="h-3 w-3" />
                    <span class="hidden sm:inline">{{ t('dish3d.wireframe') }}</span>
                </button>
            </div>

            <div class="flex items-center gap-1">
                <button
                    type="button"
                    :aria-label="t('dish3d.zoom_in')"
                    :title="t('dish3d.zoom_in')"
                    class="rounded-lg bg-white/10 p-1.5 transition hover:bg-white/20"
                    @click="adjustZoom(0.84)"
                >
                    <ZoomIn class="h-3.5 w-3.5" />
                </button>
                <button
                    type="button"
                    :aria-label="t('dish3d.zoom_out')"
                    :title="t('dish3d.zoom_out')"
                    class="rounded-lg bg-white/10 p-1.5 transition hover:bg-white/20"
                    @click="adjustZoom(1.18)"
                >
                    <ZoomOut class="h-3.5 w-3.5" />
                </button>
                <button
                    type="button"
                    :aria-label="t('dish3d.reset_camera')"
                    :title="t('dish3d.reset_camera')"
                    class="rounded-lg bg-white/10 p-1.5 transition hover:bg-white/20"
                    @click="resetCamera"
                >
                    <RotateCcw class="h-3.5 w-3.5" />
                </button>
            </div>
        </div>
    </div>
</template>
