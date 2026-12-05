/* 도그워크 - 3D 모델(GLB) 읽기: Draco로 줄인 모델도 읽는다. 모든 화면이 해제기(일꾼) 하나를 같이 쓴다 */
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { DRACOLoader } from 'three/addons/loaders/DRACOLoader.js';

const draco = new DRACOLoader();
draco.setDecoderPath(new URL('../vendor/three/addons/libs/draco/gltf/', import.meta.url).href);
draco.setWorkerLimit(Math.max(1, Math.min(4, (navigator.hardwareConcurrency || 4) - 1)));

export function gltfLoader() {
  const l = new GLTFLoader();
  l.setDRACOLoader(draco);
  return l;
}
