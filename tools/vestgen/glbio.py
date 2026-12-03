import json, struct, numpy as np

def read_glb(path):
    data = open(path, 'rb').read()
    magic, ver, total = struct.unpack('<III', data[:12])
    off = 12; js = None; binc = b''
    while off < len(data):
        ln, ty = struct.unpack('<II', data[off:off+8]); off += 8
        chunk = data[off:off+ln]; off += ln
        if ty == 0x4E4F534A: js = json.loads(chunk.decode('utf8'))
        elif ty == 0x004E4942: binc = chunk
    return js, binc

CT = {5120: np.int8, 5121: np.uint8, 5122: np.int16, 5123: np.uint16, 5125: np.uint32, 5126: np.float32}
NC = {'SCALAR': 1, 'VEC2': 2, 'VEC3': 3, 'VEC4': 4, 'MAT4': 16, 'MAT3': 9, 'MAT2': 4}

def accessor(js, binc, idx):
    a = js['accessors'][idx]
    bv = js['bufferViews'][a['bufferView']]
    dt = np.dtype(CT[a['componentType']]); n = NC[a['type']]
    stride = bv.get('byteStride') or dt.itemsize * n
    start = bv.get('byteOffset', 0) + a.get('byteOffset', 0)
    cnt = a['count']
    if stride == dt.itemsize * n:
        arr = np.frombuffer(binc, dtype=dt, count=cnt * n, offset=start).reshape(cnt, n)
    else:
        arr = np.zeros((cnt, n), dtype=dt)
        for i in range(cnt):
            arr[i] = np.frombuffer(binc, dtype=dt, count=n, offset=start + i * stride)
    if a.get('normalized'):
        if dt == np.uint8: arr = arr.astype(np.float32) / 255.0
        elif dt == np.uint16: arr = arr.astype(np.float32) / 65535.0
    return arr

def node_world(js):
    nodes = js['nodes']; n = len(nodes)
    parent = [-1] * n
    for i, nd in enumerate(nodes):
        for c in nd.get('children', []): parent[c] = i
    def local(nd):
        if 'matrix' in nd: return np.array(nd['matrix'], dtype=np.float64).reshape(4, 4).T
        t = np.array(nd.get('translation', [0, 0, 0]), dtype=np.float64)
        q = np.array(nd.get('rotation', [0, 0, 0, 1]), dtype=np.float64)
        s = np.array(nd.get('scale', [1, 1, 1]), dtype=np.float64)
        x, y, z, w = q
        R = np.array([[1-2*(y*y+z*z), 2*(x*y-z*w), 2*(x*z+y*w)], [2*(x*y+z*w), 1-2*(x*x+z*z), 2*(y*z-x*w)], [2*(x*z-y*w), 2*(y*z+x*w), 1-2*(x*x+y*y)]])
        M = np.eye(4); M[:3, :3] = R * s; M[:3, 3] = t
        return M
    W = [None] * n
    def rec(i):
        if W[i] is not None: return W[i]
        L = local(nodes[i])
        W[i] = (rec(parent[i]) @ L) if parent[i] >= 0 else L
        return W[i]
    for i in range(n): rec(i)
    return W, parent

def skinned_prims(js, binc):
    """모든 skin 이 걸린 메시 프리미티브를 돌려준다: dict(name, pos, nrm, uv, joints, weights, idx, node, skin)"""
    out = []
    for ni, nd in enumerate(js['nodes']):
        if 'mesh' not in nd: continue
        mesh = js['meshes'][nd['mesh']]
        for pi, pr in enumerate(mesh['primitives']):
            at = pr['attributes']
            d = dict(name=mesh.get('name', ''), node=ni, skin=nd.get('skin'), prim=pi)
            d['pos'] = accessor(js, binc, at['POSITION']).astype(np.float64)
            d['nrm'] = accessor(js, binc, at['NORMAL']).astype(np.float64) if 'NORMAL' in at else None
            d['uv'] = accessor(js, binc, at['TEXCOORD_0']).astype(np.float64) if 'TEXCOORD_0' in at else None
            d['joints'] = accessor(js, binc, at['JOINTS_0']).astype(np.int64) if 'JOINTS_0' in at else None
            d['weights'] = accessor(js, binc, at['WEIGHTS_0']).astype(np.float64) if 'WEIGHTS_0' in at else None
            d['idx'] = accessor(js, binc, pr['indices']).astype(np.int64).reshape(-1, 3) if 'indices' in pr else np.arange(len(d['pos'])).reshape(-1, 3)
            d['material'] = pr.get('material')
            out.append(d)
    return out
